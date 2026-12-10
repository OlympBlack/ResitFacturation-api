<?php

namespace App\Services\Caisse;

use App\Models\Caisse\Facture;
use App\Models\Caisse\FactureLigne;
use App\Models\Caisse\FactureNormalisation;
use App\Services\Dgi\DgiClientFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Orchestration de la normalisation DGI d'une facture.
 *
 * Garanties :
 *  - une seule tentative active par facture (verrou BDD) ;
 *  - une facture n'est « confirmee » qu'après réception d'un codeMECeFDGI non vide ;
 *  - chaque tentative (requêtes/réponses comprises) est tracée dans facture_normalisations ;
 *  - avant toute nouvelle tentative, l'état des demandes en attente est vérifié
 *    pour éviter de créer plusieurs factures DGI pour une même opération.
 */
class FactureNormalisationService
{
    public function __construct(
        protected DgiClientFactory $clientFactory,
        protected FactureCalculService $calculService
    ) {
    }

    /**
     * Déclenche la normalisation complète (soumission + confirmation).
     */
    public function normaliser(Facture $facture, ?int $userId = null): FactureNormalisation
    {
        return DB::transaction(function () use ($facture, $userId) {
            // Verrou : une seule tentative active à la fois
            $factureVerrouillee = Facture::whereKey($facture->id)->lockForUpdate()->first();

            // Une facture annulée / ayant déjà un avoir DGI ne peut pas être renormalisée
            if ($factureVerrouillee->statut === Facture::STATUT_ANNULLEE) {
                throw new \RuntimeException(
                    'Cette facture a été annulée avec émission d\'une facture d\'avoir DGI et ne peut plus être normalisée.'
                );
            }

            $derniere = $factureVerrouillee->normalisations()->latest('id')->first();
            if ($derniere && in_array($derniere->statut, ['en_attente'], true)) {
                throw new \RuntimeException(
                    'Une tentative de normalisation est déjà en cours pour cette facture.'
                );
            }

            $tentative = ($derniere->tentative ?? 0) + 1;
            $config = \App\Models\Caisse\DgiConfiguration::active()->first();

            $normalisation = FactureNormalisation::create([
                'facture_id' => $factureVerrouillee->id,
                'tentative' => $tentative,
                'environnement' => $config->environnement ?? 'test',
                'e_mcf_nim' => $config->nim ?? null,
                'statut' => 'en_attente',
                'user_id' => $userId,
            ]);

            $client = $this->clientFactory->make($config);

            // Garde-fou anti-doublon : une facture DGI peut déjà exister pour
            // cette facture locale si une tentative précédente a été interrompue.
            $statut = $client->statut();
            $uidExistant = $this->rechercherUidEnAttente($statut, $factureVerrouillee);
            if ($uidExistant) {
                return $this->finaliserAvecUid($factureVerrouillee, $normalisation, $client, $uidExistant);
            }

            $payload = $this->construirePayload($factureVerrouillee, $userId);
            $normalisation->request_json = $payload;
            $normalisation->save();

            $reponse = $client->soumettreFacture($payload);
            $normalisation->response_json = $reponse;

            if (!empty($reponse['errorCode']) || empty($reponse['uid'])) {
                $normalisation->statut = 'rejetee';
                $normalisation->error_code = $reponse['errorCode'] ?? null;
                $normalisation->error_desc = $reponse['errorDesc'] ?? 'Réponse invalide de l\'API DGI';
                $normalisation->save();

                return $normalisation;
            }

            $normalisation->uid = $reponse['uid'];
            $normalisation->save();

            // Contrôle croisé des totaux avant confirmation (recommandation DGI)
            $ecart = $this->detecterEcartTotaux($factureVerrouillee, $reponse);
            if ($ecart !== null) {
                $normalisation->statut = 'ecart_totaux';
                $normalisation->error_desc = $ecart;
                $normalisation->save();

                return $normalisation;
            }

            return $this->finaliserAvecUid($factureVerrouillee, $normalisation, $client, $reponse['uid']);
        });
    }

    /**
     * Confirmation d'une facture restée en attente de finalisation.
     */
    public function confirmerEnAttente(Facture $facture, ?int $userId = null): FactureNormalisation
    {
        return DB::transaction(function () use ($facture, $userId) {
            $normalisation = $facture->normalisations()
                ->where('statut', 'en_attente')
                ->whereNotNull('uid')
                ->latest('id')
                ->first();

            if (!$normalisation) {
                throw new \RuntimeException('Aucune demande de facture en attente à confirmer.');
            }

            $client = $this->clientFactory->make();
            $normalisation->user_id = $userId ?? $normalisation->user_id;
            $normalisation->save();

            return $this->finaliserAvecUid($facture, $normalisation, $client, $normalisation->uid);
        });
    }

    /**
     * Annule une facture déjà normalisée (statut confirmée) ou en attente.
     * Pour une facture confirmée, émet obligatoirement une Facture d'Avoir (FA) auprès de l'e-MCF DGI
     * avec pour référence le code MECeF/DGI de la facture d'origine.
     * Récupère les nouveaux éléments de sécurité DGI de l'avoir (compteur FA, nouveau code MECeF, nouveau QR code).
     */
    public function annulerFactureNormalisee(Facture $facture, ?int $userId = null): FactureNormalisation
    {
        return DB::transaction(function () use ($facture, $userId) {
            $factureVerrouillee = Facture::whereKey($facture->id)->lockForUpdate()->first();

            // 1. Vérifier si la facture a déjà été annulée
            if ($factureVerrouillee->statut === Facture::STATUT_ANNULLEE) {
                throw new \RuntimeException('Cette facture a déjà été annulée (facture d\'avoir déjà émise).');
            }

            // 2. Vérifier s'il y a une demande en attente d'abord (non encore confirmée)
            $enAttente = $factureVerrouillee->normalisations()
                ->where('statut', 'en_attente')
                ->whereNotNull('uid')
                ->latest('id')
                ->first();

            if ($enAttente) {
                return $this->annulerEnAttente($factureVerrouillee, $userId);
            }

            // 3. Chercher la dernière normalisation confirmée avec code MECeF/DGI
            $confirmee = $factureVerrouillee->normalisations()
                ->where('statut', 'confirmee')
                ->whereNotNull('code_meccef_dgi')
                ->latest('id')
                ->first();

            if (!$confirmee) {
                throw new \RuntimeException('Aucune normalisation confirmée à annuler pour cette facture.');
            }

            $config = \App\Models\Caisse\DgiConfiguration::active()->first();
            $client = $this->clientFactory->make($config);

            // 4. Construire le payload de la facture d'avoir (FA ou EA)
            $typeDgi = $factureVerrouillee->typeFacture?->code_dgi ?? 'FV';
            $typeAvoir = ($typeDgi === 'EV') ? 'EA' : 'FA';

            $payloadAvoir = $this->construirePayload($factureVerrouillee, $userId);
            $payloadAvoir['type'] = $typeAvoir;
            $payloadAvoir['reference'] = $confirmee->code_meccef_dgi;

            // 5. Soumettre la facture d'avoir à l'API e-MCF DGI
            $reponseSoumission = $client->soumettreFacture($payloadAvoir);

            if (!empty($reponseSoumission['errorCode']) || empty($reponseSoumission['uid'])) {
                $errCode = $reponseSoumission['errorCode'] ?? 'ERR';
                $errDesc = $reponseSoumission['errorDesc'] ?? 'Échec de soumission de la facture d\'avoir auprès de la DGI.';
                Log::error("Erreur soumission avoir DGI facture {$factureVerrouillee->id}: [{$errCode}] {$errDesc}");
                throw new \RuntimeException("Erreur DGI [{$errCode}] : {$errDesc}");
            }

            $uidAvoir = $reponseSoumission['uid'];

            // 6. Finaliser / Confirmer l'avoir auprès de l'API e-MCF DGI
            $reponseFinalisation = $client->finaliserFacture($uidAvoir, 'confirm');

            if (!empty($reponseFinalisation['errorCode'])) {
                $errCode = $reponseFinalisation['errorCode'] ?? 'ERR';
                $errDesc = $reponseFinalisation['errorDesc'] ?? 'Échec de confirmation de la facture d\'avoir auprès de la DGI.';
                Log::error("Erreur confirmation avoir DGI facture {$factureVerrouillee->id}: [{$errCode}] {$errDesc}");
                throw new \RuntimeException("Erreur DGI [{$errCode}] : {$errDesc}");
            }

            // 7. Marquer la normalisation de vente précédente comme annulée
            $confirmee->statut = 'annulee';
            $confirmee->user_id = $userId ?? $confirmee->user_id;
            $confirmee->save();

            // 8. Enregistrer la nouvelle normalisation confirmée représentant l'AVOIR (avec compteur FA)
            $tentative = ($factureVerrouillee->normalisations()->max('tentative') ?? 0) + 1;
            $normalisationAvoir = FactureNormalisation::create([
                'facture_id' => $factureVerrouillee->id,
                'tentative' => $tentative,
                'environnement' => $config->environnement ?? 'test',
                'e_mcf_nim' => $reponseFinalisation['nim'] ?? ($config->nim ?? null),
                'statut' => 'confirmee',
                'uid' => $uidAvoir,
                'code_meccef_dgi' => $reponseFinalisation['codeMECeFDGI'] ?? null,
                'counters' => $reponseFinalisation['counters'] ?? null,
                'qr_code' => $reponseFinalisation['qrCode'] ?? null,
                'dgi_datetime' => $reponseFinalisation['dateTime'] ?? now()->format('d/m/Y H:i:s'),
                'confirmed_at' => now(),
                'user_id' => $userId,
                'request_json' => $payloadAvoir,
                'response_json' => $reponseFinalisation,
            ]);

            // 9. Mettre à jour l'état de la facture en ANNULÉE avec la référence d'origine
            $factureVerrouillee->statut = Facture::STATUT_ANNULLEE;
            $factureVerrouillee->reference_origine = $confirmee->code_meccef_dgi;
            $factureVerrouillee->save();

            Log::info("Facture d'avoir DGI émise pour la facture {$factureVerrouillee->id} : Code {$normalisationAvoir->code_meccef_dgi}, Compteur {$normalisationAvoir->counters}");

            return $normalisationAvoir;
        });
    }

    /**
     * Annulation d'une facture en attente de finalisation (uniquement avant finalisation).
     */
    public function annulerEnAttente(Facture $facture, ?int $userId = null): FactureNormalisation
    {
        return DB::transaction(function () use ($facture, $userId) {
            $normalisation = $facture->normalisations()
                ->where('statut', 'en_attente')
                ->whereNotNull('uid')
                ->latest('id')
                ->first();

            if (!$normalisation) {
                throw new \RuntimeException('Aucune demande de facture en attente à annuler.');
            }

            $client = $this->clientFactory->make();
            $reponse = $client->finaliserFacture($normalisation->uid, 'cancel');

            $normalisation->statut = 'annulee';
            $normalisation->response_json = $reponse;
            $normalisation->user_id = $userId ?? $normalisation->user_id;
            $normalisation->save();

            return $normalisation;
        });
    }

    protected function finaliserAvecUid(
        Facture $facture,
        FactureNormalisation $normalisation,
        \App\Services\Dgi\DgiClientInterface $client,
        string $uid
    ): FactureNormalisation {
        $reponse = $client->finaliserFacture($uid, 'confirm');
        $normalisation->uid = $uid;
        $normalisation->response_json = $reponse;

        if (!empty($reponse['errorCode'])) {
            $normalisation->statut = in_array($reponse['errorCode'], ['20'], true) ? 'erreur_api' : 'rejetee';
            $normalisation->error_code = $reponse['errorCode'];
            $normalisation->error_desc = $reponse['errorDesc'] ?? null;
            $normalisation->save();

            return $normalisation;
        }

        $code = $reponse['codeMECeFDGI'] ?? null;
        if (empty($code)) {
            // La DGI renvoie les éléments de sécurité vides lorsque la facture est annulée
            $normalisation->statut = 'annulee';
            $normalisation->save();

            return $normalisation;
        }

        $normalisation->statut = 'confirmee';
        $normalisation->code_meccef_dgi = $code;
        $normalisation->qr_code = $reponse['qrCode'] ?? null;
        $normalisation->counters = $reponse['counters'] ?? null;
        $normalisation->dgi_datetime = $reponse['dateTime'] ?? null;
        $normalisation->e_mcf_nim = $reponse['nim'] ?? $normalisation->e_mcf_nim;
        $normalisation->confirmed_at = now();
        $normalisation->save();

        $facture->statut = Facture::STATUT_EMISEE;
        $facture->save();

        return $normalisation;
    }

    /**
     * Construit le InvoiceRequestDataDto à partir de la facture locale.
     *
     * Structure conforme à la spécification Swagger e-MCF :
     *  - items[].price : entier, prix unitaire TTC ;
     *  - operator       : identité de l'opérateur (obligatoire, sinon erreur 13) ;
     *  - payment        : tableau de PaymentDto.
     */
    public function construirePayload(Facture $facture, ?int $userId = null): array
    {
        $config = \App\Models\Caisse\DgiConfiguration::active()->first();
        $typeDgi = $facture->typeFacture?->code_dgi ?? 'FV';

        $isAvoir = $typeDgi === 'FA' || $typeDgi === 'EA';

        $items = $facture->lignes->map(function (FactureLigne $ligne) use ($isAvoir) {
            $taxGroup = strtoupper((string) $ligne->tax_group);
            if (!in_array($taxGroup, ['A', 'B', 'C', 'D', 'E', 'F'], true)) {
                // Repli : une ligne avec TVA est taxée en B (18 %), sinon F (0 %).
                $taxGroup = (float) $ligne->taux_tva > 0 ? 'B' : 'F';
            }

            $item = [
                'name' => $ligne->designation,
                'price' => $isAvoir ? -(int) round((float) $ligne->prix_unitaire) : (int) round((float) $ligne->prix_unitaire),
                'quantity' => (float) $ligne->quantite,
                'taxGroup' => $taxGroup,
            ];
            if ($ligne->rubrique_code) {
                $item['code'] = $ligne->rubrique_code;
            }

            return $item;
        })->values()->all();

        $aibCode = null;
        if ($facture->typeAib?->code_dgi && in_array(strtoupper($facture->typeAib->code_dgi), ['A', 'B'], true)) {
            $aibCode = strtoupper($facture->typeAib->code_dgi);
        } elseif ((float) $facture->taux_aib === 1.0) {
            $aibCode = 'A';
        } elseif ((float) $facture->taux_aib === 5.0) {
            $aibCode = 'B';
        }

        $payload = [
            'ifu' => $config->ifu ?? $facture->justificatif?->emetteur?->ifu,
            'aib' => $aibCode,
            'type' => $typeDgi,
            'items' => $items,
            'operator' => $this->resoudreOperateur($facture, $userId),
        ];

        if ($facture->client) {
            $client = $facture->client;
            $nomClient = $client->clientMoral?->raison_sociale
                ?? trim(($client->clientPhysique?->nom ?? '') . ' ' . ($client->clientPhysique?->prenoms ?? ''))
                ?: null;

            $clientPayload = array_filter([
                'ifu' => $client->ifu ?: null,
                'name' => $nomClient ?: null,
                'contact' => $client->email ?: null,
                'address' => $client->adresseClient?->adresse ?: null,
            ]);
            if ($clientPayload !== []) {
                $payload['client'] = $clientPayload;
            }
        }

        $modePaiement = $facture->justificatif?->mode_paiement;
        $nomPaiement = match (strtolower((string) $modePaiement)) {
            'espèce', 'especes', 'cash' => 'ESPECES',
            'cheque', 'chèque' => 'CHEQUES',
            'virement' => 'VIREMENT',
            'carte_bancaire', 'carte' => 'CARTEBANCAIRE',
            'mobile_money', 'mobile money' => 'MOBILEMONEY',
            'credit', 'crédit' => 'CREDIT',
            'autre' => 'AUTRE',
            default => 'ESPECES',
        };
        $amountTotal = (int) round((float) $facture->montant_total);
        $payload['payment'] = [[
            'name' => $nomPaiement,
            'amount' => $isAvoir ? -$amountTotal : $amountTotal,
        ]];

        // Avoirs : référence de 24 caractères = code MECeF/DGI de la facture d'origine
        if ($isAvoir) {
            $payload['reference'] = $facture->reference_origine;
        }

        return array_filter($payload, fn ($v) => $v !== null);
    }

    /**
     * Identité de l'opérateur transmise à l'e-MCF (id + nom).
     */
    protected function resoudreOperateur(Facture $facture, ?int $userId = null): array
    {
        $user = null;

        if ($userId) {
            $user = \App\Models\User::find($userId);
        }
        if (!$user && auth()->check()) {
            $user = auth()->user();
        }
        if (!$user && $facture->created_by) {
            $user = \App\Models\User::find($facture->created_by);
        }

        return [
            'id' => (string) ($user->id ?? $facture->created_by ?? 0),
            'name' => $user->name ?? 'Opérateur ResitFacturation',
        ];
    }

    /**
     * Détecte un écart entre les totaux locaux et les totaux renvoyés par l'e-MCF.
     * Retourne une description d'écart ou null si tout est conforme.
     */
    protected function detecterEcartTotaux(Facture $facture, array $reponse): ?string
    {
        if (!isset($reponse['total'])) {
            return null;
        }

        $totalApi = (float) $reponse['total'];
        $totalLocal = (float) $facture->montant_total;

        if (abs($totalApi - $totalLocal) > 1.0) {
            return sprintf(
                'Écart entre le total local (%s) et le total calculé par la DGI (%s).',
                number_format($totalLocal, 2, ',', ' '),
                number_format($totalApi, 2, ',', ' ')
            );
        }

        return null;
    }

    protected function rechercherUidEnAttente(array $statut, Facture $facture): ?string
    {
        // Pas de champ métier standard pour retrouver la demande : la détection
        // repose sur les uid déjà persistés localement.
        $uidConnus = $facture->normalisations()->whereNotNull('uid')->pluck('uid')->all();

        foreach ($statut['pendingRequestsList'] ?? [] as $pending) {
            if (in_array($pending['uid'] ?? null, $uidConnus, true)) {
                return $pending['uid'];
            }
        }

        return null;
    }
}