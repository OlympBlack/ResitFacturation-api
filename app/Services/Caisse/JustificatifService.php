<?php

namespace App\Services\Caisse;

use App\Models\Agent\Agent;
use App\Models\Caisse\BonDeCaisse;
use App\Models\Caisse\Facture;
use App\Models\Caisse\GroupeFacturation;
use App\Models\Caisse\Justificatif;
use App\Models\Client\Client;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Service de gestion des justificatifs (factures, bons de caisse, reçus).
 */
class JustificatifService
{
    public function __construct(protected FactureCalculService $calculService) {}

    /**
     * Crée ou met à jour un justificatif
     */
    public function saveJustificatif(array $validatedData, ?Justificatif $justificatif = null): mixed
    {
        return DB::transaction(function () use ($justificatif, $validatedData) {
            try {
                // Préparer les données pour le justificatif
                $justificatifData = $this->prepareJustificatifData($validatedData);

                // Gestion du fichier
                if (isset($validatedData['fichier']) && $validatedData['fichier'] instanceof UploadedFile) {
                    $justificatifData['fichier'] = $this->handleFichier($justificatif, $validatedData['fichier']);
                }

                // Mise à jour ou création du justificatif
                if ($justificatif) {
                    $justificatif->update($justificatifData);
                    Log::info("Justificatif mis à jour avec succès. ID: {$justificatif->id}");
                } else {
                    $justificatif = Justificatif::create($justificatifData);
                    Log::info("Justificatif créé avec succès. ID: {$justificatif->id}");
                }

                // Création / mise à jour de l'enregistrement spécifique au type
                $this->saveTypeSpecificRecord($justificatif, $validatedData);

                return $justificatif;

            } catch (Exception $e) {
                Log::error('Erreur lors de la sauvegarde du justificatif: '.$e->getMessage());
                throw $e;
            }
        });
    }

    /**
     * Prépare les données du justificatif
     */
    private function prepareJustificatifData(array $data): array
    {
        $justificatifData = [];

        // Champs de base — utiliser null coalescing pour supporter les updates partiels
        foreach (['numero', 'source', 'type', 'montant', 'date', 'mode_paiement', 'description'] as $field) {
            if (array_key_exists($field, $data)) {
                $justificatifData[$field] = $data[$field];
            }
        }

        // Gestion de l'émetteur
        if (isset($data['emetteur_type'])) {
            if ($data['emetteur_type'] === 'autre') {
                $justificatifData['nom_emetteur'] = $data['nom_emetteur'] ?? null;
                $justificatifData['emetteur_type'] = null;
                $justificatifData['emetteur_id'] = null;
            } else {
                $justificatifData['emetteur_type'] = $this->resolvePolymorphicModel($data['emetteur_type']);
                $justificatifData['emetteur_id'] = $data['emetteur_id'] ?? null;
                $justificatifData['nom_emetteur'] = null;
            }
        }

        // Gestion du destinataire
        if (isset($data['destinataire_type'])) {
            if ($data['destinataire_type'] === 'autre') {
                $justificatifData['nom_destinataire'] = $data['nom_destinataire'] ?? null;
                $justificatifData['destinataire_type'] = null;
                $justificatifData['destinataire_id'] = null;
            } else {
                $justificatifData['destinataire_type'] = $this->resolvePolymorphicModel($data['destinataire_type']);
                $justificatifData['destinataire_id'] = $data['destinataire_id'] ?? null;
                $justificatifData['nom_destinataire'] = null;
            }
        }

        return $justificatifData;
    }

    /**
     * Génère automatiquement le numéro du justificatif.
     *
     * @throws Exception
     */
    public function generateNumeroJustificatif(): string
    {
        try {
            $prefix = 'JSTF';
            $year = now()->year;

            // Récupérer le dernier justificatif de l'année en cours
            $lastJustificatif = Justificatif::whereYear('created_at', $year)
                ->where('source', 'interne')
                ->latest('created_at')
                ->first();

            $lastNumero = $lastJustificatif ? $lastJustificatif->numero : null;
            $nextSequence = 1;

            if ($lastNumero) {
                // Extraire la séquence du dernier numéro
                $pattern = '/^'.preg_quote($prefix, '/').'-'.$year.'(\d{4})-\d{4}$/';
                if (preg_match($pattern, $lastNumero, $matches)) {
                    $nextSequence = (int) $matches[1] + 1;
                }
            }

            $nextSequencePadded = str_pad($nextSequence, 4, '0', STR_PAD_LEFT);
            $randomPart = str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT);

            return "{$prefix}-{$year}{$nextSequencePadded}-{$randomPart}";

        } catch (Exception $e) {
            Log::error('Erreur lors de la génération du numéro de justificatif: '.$e->getMessage());
            throw new Exception('Impossible de générer le numéro de justificatif');
        }
    }

    /**
     * Gère l'ajout et le remplacement du fichier
     */
    private function handleFichier(?Justificatif $justificatif, UploadedFile $newFile): ?string
    {
        try {
            // Déplacer l'ancien fichier dans la corbeille s'il existe
            if ($justificatif && $justificatif->fichier) {
                $this->moveFileToTrash($justificatif->fichier);
            }

            // Valider le type de fichier
            $allowedMimes = [
                'image/jpeg', 'image/jpg', 'image/png',
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ];

            if (! in_array($newFile->getMimeType(), $allowedMimes)) {
                throw new InvalidArgumentException('Type de fichier non autorisé');
            }

            // Valider la taille du fichier (max 2MB)
            if ($newFile->getSize() > 2 * 1024 * 1024) {
                throw new InvalidArgumentException('Le fichier ne doit pas dépasser 2MB');
            }

            // Générer un nom de fichier unique
            $extension = $newFile->getClientOriginalExtension();
            $filename = 'justificatif_'.time().'_'.uniqid().'.'.$extension;

            // Stocker le nouveau fichier
            $path = $newFile->storeAs('caisse/justificatifs', $filename, 'public');

            return $path;

        } catch (Exception $e) {
            Log::error('Erreur lors du traitement du fichier: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * Déplace un fichier existant dans un dossier "corbeille"
     */
    public function moveFileToTrash(string $filePath): bool
    {
        try {
            if (! Storage::disk('public')->exists($filePath)) {
                return false;
            }

            $filename = basename($filePath);
            $trashPath = 'caisse/justificatifs/trash/'.$filename;

            // Créer le dossier trash s'il n'existe pas
            if (! Storage::disk('public')->exists('caisse/justificatifs/trash')) {
                Storage::disk('public')->makeDirectory('caisse/justificatifs/trash');
            }

            return Storage::disk('public')->move($filePath, $trashPath);

        } catch (Exception $e) {
            Log::error('Erreur lors du déplacement du fichier vers la corbeille: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Résout le modèle polymorphique en fonction de la clé.
     */
    private function resolvePolymorphicModel(string $type): string
    {
        $type = strtolower(trim($type));

        return match ($type) {
            'agent' => Agent::class,
            'client' => Client::class,
            default => throw new InvalidArgumentException("Type polymorphique '{$type}' non reconnu. Types valides: agent, client"),
        };
    }

    /**
     * Crée ou met à jour l'enregistrement spécifique au type (Facture, BonDeCaisse, Recu)
     */
    private function saveTypeSpecificRecord(Justificatif $justificatif, array $data): void
    {
        $type = strtolower($justificatif->type);

        switch ($type) {
            case 'facture':
                $factureData = $data['facture'] ?? [];
                $lignes = $factureData['lignes'] ?? null;
                unset($factureData['lignes']);

                if ($lignes !== null) {
                    $factureData = array_merge($factureData, $this->resoudreTotauxLignes($lignes));
                }

                if (!empty($factureData['taux_aib']) && (float) $factureData['taux_aib'] > 0) {
                    $factureData['montant_aib'] = round(((float) ($factureData['montant_ht'] ?? 0)) * (float) $factureData['taux_aib'] / 100, 0);
                    $factureData['montant_total'] = round(((float) ($factureData['montant_ttc'] ?? 0)) + $factureData['montant_aib'], 2);
                    $factureData['montant_restant'] = $factureData['montant_total'];
                }

                if ($justificatif->facture) {
                    $factureModel = $justificatif->facture;
                    $factureModel->update($factureData);
                } else {
                    $factureModel = $justificatif->facture()->create(array_merge($factureData, [
                        'justificatif_id' => $justificatif->id,
                    ]));
                }

                if ($lignes !== null) {
                    $factureModel->lignes()->delete();
                    $factureModel->lignes()->createMany($this->normaliserLignes($lignes));
                }
                break;

            case 'bon de caisse':
                $bonData = $data['bon_de_caisse'] ?? [];
                if ($justificatif->bonDeCaisse) {
                    $justificatif->bonDeCaisse->update($bonData);
                } else {
                    $justificatif->bonDeCaisse()->create(array_merge($bonData, [
                        'justificatif_id' => $justificatif->id,
                    ]));
                }
                break;

            case 'reçu':
                $recuData = $data['recu'] ?? [];
                if ($justificatif->recu) {
                    $justificatif->recu->update($recuData);
                } else {
                    $justificatif->recu()->create(array_merge($recuData, [
                        'justificatif_id' => $justificatif->id,
                    ]));
                }
                break;
        }
    }

    /**
     * Calcule HT/VA/TTC par ligne et les totaux de la facture à partir d'un
     * tableau de lignes fournies par le client. Le prix unitaire est considéré TTC.
     */
    private function resoudreTotauxLignes(array $lignes): array
    {
        $normalisees = $this->calculService->calculerTotaux($this->normaliserLignes($lignes));

        return [
            'montant_ht' => $normalisees['montant_ht'],
            'tva' => $normalisees['tva'],
            'montant_ttc' => $normalisees['montant_ttc'],
            'montant_total' => $normalisees['montant_total'],
            'montant_restant' => $normalisees['montant_restant'],
        ];
    }

    /**
     * Normalise chaque ligne (calculs serveur) pour persistance.
     */
    private function normaliserLignes(array $lignes): array
    {
        $groupes = GroupeFacturation::where('actif', true)->get()->keyBy(function ($g) {
            return strtoupper($g->code);
        });

        $resultat = [];
        foreach (array_values($lignes) as $index => $ligne) {
            $taxGroup = strtoupper((string) ($ligne['tax_group'] ?? ''));
            if ($taxGroup === '') {
                $tauxLigne = isset($ligne['taux_tva']) ? (float) $ligne['taux_tva'] : 0;
                $taxGroup = $tauxLigne > 0 ? 'B' : 'F';
            }

            $groupe = $groupes->get($taxGroup);
            if ($groupe) {
                $taxGroup = strtoupper($groupe->code);
                if (array_key_exists('taux_tva', $ligne) === false || $ligne['taux_tva'] === null || $ligne['taux_tva'] === '') {
                    $ligne['taux_tva'] = (float) $groupe->taux_tva;
                } else {
                    // Forcer le taux depuis le groupe sélectionné
                    $ligne['taux_tva'] = (float) $groupe->taux_tva;
                }
            }

            $ligneCalculee = $this->calculService->construireLigne(
                designation: $ligne['designation'] ?? 'Ligne '.($index + 1),
                prixUnitaireTtc: (float) ($ligne['prix_unitaire'] ?? 0),
                quantite: (float) ($ligne['quantite'] ?? 1),
                tauxTva: isset($ligne['taux_tva']) ? (float) $ligne['taux_tva'] : null,
                taxGroup: $taxGroup ?: null,
                rubriqueCode: $ligne['rubrique_code'] ?? null,
                ordre: $ligne['ordre'] ?? $index,
                unite: $ligne['unite'] ?? 'unité',
            );

            $ligneCalculee['tax_group'] = $taxGroup ?: ($ligneCalculee['tax_group'] ?? null);
            $ligneCalculee['source_paiement_id'] = $ligne['source_paiement_id'] ?? null;
            $resultat[] = $ligneCalculee;
        }

        return $resultat;
    }

    /**
     * Supprime définitivement un fichier
     */
    public function deleteFile(string $filePath): bool
    {
        try {
            if (Storage::disk('public')->exists($filePath)) {
                return Storage::disk('public')->delete($filePath);
            }

            return false;
        } catch (Exception $e) {
            Log::error('Erreur lors de la suppression du fichier: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Récupère l'URL publique d'un fichier
     */
    public function getFileUrl(?string $filePath): ?string
    {
        if (! $filePath) {
            return null;
        }

        return Storage::disk('public')->url($filePath);
    }

    /**
     * Vérifie si un fichier existe
     */
    public function fileExists(?string $filePath): bool
    {
        if (! $filePath) {
            return false;
        }

        return Storage::disk('public')->exists($filePath);
    }
}