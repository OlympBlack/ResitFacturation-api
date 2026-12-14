<?php

namespace App\Services\Caisse;

/**
 * Calculs centraux des factures.
 * Toutes les règles de calcul passent par ce service pour éviter la
 * duplication et permettre une validation unitaire.
 */
class FactureCalculService
{
    public const TAUX_FRAIS_GESTION_DEFAUT = 12.0;
    public const TAUX_TVA_DEFAUT = 18.0;

    /**
     * Rubriques de la facture de gestion locative :
     *  - B : frais de gestion (taxable) = loyer brut x taux_frais + TVA
     *  - F : part du propriétaire (non taxable)
     *
     * Deux modes pour la part du propriétaire :
     *  - 'net'  : F = loyer brut - frais de gestion TTC  (conforme à l'exemplaire de facture)
     *  - 'brut' : F = loyer brut                        (hypothèse du cahier des charges)
     *
     * @param float $loyerBrut
     * @param float|null $tauxFraisGestion en % (12 par défaut)
     * @param float|null $tauxTva en % (18 par défaut)
     * @param string $modePartProprietaire 'net' ou 'brut'
     * @return array{lignes: array, totaux: array}
     */
    public function calculerGestionLocative(
        float $loyerBrut,
        ?float $tauxFraisGestion = null,
        ?float $tauxTva = null,
        string $modePartProprietaire = 'net'
    ): array {
        if ($loyerBrut < 0) {
            throw new \InvalidArgumentException('Le loyer brut ne peut pas être négatif.');
        }
        if (!in_array($modePartProprietaire, ['net', 'brut'], true)) {
            throw new \InvalidArgumentException("Mode de part du propriétaire invalide : {$modePartProprietaire}.");
        }

        $tauxFrais = $tauxFraisGestion ?? self::TAUX_FRAIS_GESTION_DEFAUT;
        $tauxTva = $tauxTva ?? self::TAUX_TVA_DEFAUT;

        // Frais de gestion : HT puis TVA (équivalent à loyer x 0,1416 avec 12 % et 18 %)
        $fraisHt = $this->arrondir($loyerBrut * $tauxFrais / 100);
        $fraisTva = $this->arrondir($fraisHt * $tauxTva / 100);
        $fraisTtc = $this->arrondir($fraisHt + $fraisTva);

        $partProprietaire = match ($modePartProprietaire) {
            'net' => $this->arrondir($loyerBrut - $fraisTtc),
            'brut' => $this->arrondir($loyerBrut),
        };

        $lignes = [
            [
                'rubrique_code' => 'B',
                'designation' => 'Frais de gestion',
                'unite' => 'unité',
                'quantite' => 1,
                'prix_unitaire' => $fraisTtc,
                'tax_group' => 'B',
                'montant_ht' => $fraisHt,
                'taux_tva' => $tauxTva,
                'montant_tva' => $fraisTva,
                'montant_ttc' => $fraisTtc,
                'ordre' => 1,
            ],
            [
                'rubrique_code' => 'F',
                'designation' => 'Part du propriétaire',
                'unite' => 'unité',
                'quantite' => 1,
                'prix_unitaire' => $partProprietaire,
                'tax_group' => 'F',
                'montant_ht' => $partProprietaire,
                'taux_tva' => 0,
                'montant_tva' => 0,
                'montant_ttc' => $partProprietaire,
                'ordre' => 2,
            ],
        ];

        return [
            'lignes' => $lignes,
            'totaux' => $this->calculerTotaux($lignes),
        ];
    }

    /**
     * Calcule les totaux d'une facture à partir de ses lignes
     * (montants HT/TVA/TTC déjà renseignés) et du taux AIB éventuel.
     * Selon la norme DGI (e-MCF), l'AIB est calculé sur le montant HT
     * et s'ajoute au Total TTC pour former le montant total (net à payer).
     */
    public function calculerTotaux(array $lignes, float $tauxAib = 0.0): array
    {
        $montantHt = 0.0;
        $montantTva = 0.0;
        $montantTtc = 0.0;

        foreach ($lignes as $ligne) {
            $montantHt += (float) ($ligne['montant_ht'] ?? 0);
            $montantTva += (float) ($ligne['montant_tva'] ?? 0);
            $montantTtc += (float) ($ligne['montant_ttc'] ?? 0);
        }

        $montantHtArrondi = $this->arrondir($montantHt);
        $montantTtcArrondi = $this->arrondir($montantTtc);
        $montantAib = $tauxAib > 0 ? round($montantHtArrondi * $tauxAib / 100, 0) : 0.0;
        $montantTotal = $this->arrondir($montantTtcArrondi + $montantAib);

        return [
            'montant_ht' => $montantHtArrondi,
            'tva' => $this->arrondir($montantTva),
            'montant_ttc' => $montantTtcArrondi,
            'montant_aib' => $montantAib,
            'montant_total' => $montantTotal,
            'montant_restant' => $montantTotal,
        ];
    }

    /**
     * Construit une ligne de facture générique à partir d'un prix unitaire TTC.
     */
    public function construireLigne(
        string $designation,
        float $prixUnitaireTtc,
        float $quantite = 1,
        ?float $tauxTva = null,
        ?string $taxGroup = null,
        ?string $rubriqueCode = null,
        int $ordre = 0,
        string $unite = 'unité'
    ): array {
        $taux = $tauxTva ?? 0.0;
        $montantTtc = $this->arrondir($prixUnitaireTtc * $quantite);
        $montantHt = $taux > 0 ? $this->arrondir($montantTtc / (1 + $taux / 100)) : $montantTtc;
        $montantTva = $this->arrondir($montantTtc - $montantHt);

        return [
            'rubrique_code' => $rubriqueCode,
            'designation' => $designation,
            'unite' => $unite,
            'quantite' => $quantite,
            'prix_unitaire' => $this->arrondir($prixUnitaireTtc),
            'tax_group' => $taxGroup,
            'montant_ht' => $montantHt,
            'taux_tva' => $taux,
            'montant_tva' => $montantTva,
            'montant_ttc' => $montantTtc,
            'ordre' => $ordre,
        ];
    }

    /**
     * Synchronise l'AIB (calculé sur le HT) et le total (TTC + AIB) d'une facture
     * non encore confirmée auprès de la DGI.
     */
    public function synchroniserAib(\App\Models\Facture $facture): void
    {
        if ((float) $facture->taux_aib <= 0) {
            return;
        }
        if ($facture->derniereNormalisation?->statut === 'confirmee') {
            return;
        }

        $aibAttendu = round(((float) $facture->montant_ht) * (float) $facture->taux_aib / 100, 0);
        $totalAttendu = round(((float) $facture->montant_ttc) + $aibAttendu, 2);

        if (
            abs((float) $facture->montant_aib - $aibAttendu) > 0.01
            || abs((float) $facture->montant_total - $totalAttendu) > 0.01
        ) {
            $facture->montant_aib = $aibAttendu;
            $facture->montant_total = $totalAttendu;
            $facture->montant_restant = max(0, round($totalAttendu - (float) $facture->montant_acompte, 2));
            $facture->save();
        }
    }

    /**
     * Arrondi au centime (2 décimales), mode half-up.
     */
    public function arrondir(float $montant): float
    {
        return round($montant + 1e-9, 2);
    }
}