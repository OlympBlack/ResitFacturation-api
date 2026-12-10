<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Caisse\FactureRequest;
use App\Http\Resources\Caisse\FactureResource;
use App\Models\Caisse\DgiConfiguration;
use App\Models\Caisse\Facture;
use App\Models\Caisse\Justificatif;
use App\Services\Caisse\JustificatifService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FactureController extends Controller
{
    protected JustificatifService $justificatifService;

    public function __construct(JustificatifService $justificatifService)
    {
        $this->justificatifService = $justificatifService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $factures = Facture::with(
            'justificatif.emetteur',
            'justificatif.destinataire',
            'justificatif.operations',
            'lignes',
            'typeFacture',
            'typeAib',
            'client.clientMoral',
            'client.clientPhysique',
            'derniereNormalisation'
        )->latest('id')->get();

        Log::info('Liste des factures récupérée avec succès.');

        return response()->json([
            'success' => true,
            'message' => 'Liste des factures récupérée avec succès.',
            'data' => FactureResource::collection($factures),
        ], 200);
    }

    /**
     * Afficher toutes les factures, y compris ceux supprimées
     */
    public function indexAll(): JsonResponse
    {
        $factures = Facture::withTrashed()->with('justificatif')->get();

        Log::info('Liste complète des factures (y compris supprimées) récupérée avec succès.');

        return response()->json([
            'success' => true,
            'message' => 'Liste complète des factures récupérée avec succès.',
            'data' => FactureResource::collection($factures),
        ], 200);
    }

    /**
     * Afficher les factures supprimés
     */
    public function indexTrashed(): JsonResponse
    {
        $factures = Facture::onlyTrashed()->with('justificatif')->get();

        Log::info('Liste des factures supprimées récupérée avec succès.');

        return response()->json([
            'success' => true,
            'message' => 'Liste des factures supprimées récupérée avec succès.',
            'data' => FactureResource::collection($factures),
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(FactureRequest $request): JsonResponse
    {
        $validatedData = $request->validated();

        // Le service attend les champs du justificatif à plat, plus une clé
        // `facture` imbriquée (même contrat que JustificatifController::store).
        $justificatifData = $validatedData['justificatif'] ?? [];
        $factureData = $validatedData['facture'] ?? [];

        $data = array_merge($justificatifData, ['facture' => $factureData]);

        if ($request->hasFile('justificatif.fichier')) {
            $data['fichier'] = $request->file('justificatif.fichier');
        } elseif ($request->hasFile('fichier')) {
            $data['fichier'] = $request->file('fichier');
        }

        // Appeler le service pour créer le justificatif : facture avec les données validées
        $justificatif = $this->justificatifService->saveJustificatif($data);

        Log::info('Nouvelle facture créée avec succès.');

        $facture = $justificatif->facture()->with([
            'lignes',
            'typeFacture',
            'typeAib',
            'client.clientMoral',
            'client.clientPhysique',
            'derniereNormalisation',
        ])->firstOrFail();

        return response()->json([
            'success' => true,
            'message' => 'Facture créée avec succès.',
            'data' => new FactureResource($facture),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(int $id): JsonResponse
    {
        $facture = Facture::with(
            'lignes',
            'typeFacture',
            'typeAib',
            'derniereNormalisation',
            'client.clientMoral',
            'client.clientPhysique',
            'justificatif.emetteur',
            'justificatif.destinataire',
            'justificatif.operations.compte'
        )->findOrFail($id);

        Log::info("Facture $id récupérée avec succès.");

        return response()->json([
            'success' => true,
            'message' => 'Facture récupérée avec succès.',
            'data' => new FactureResource($facture),
        ], 200);
    }

    /**
     * Génère et télécharge le PDF de la facture normalisée.
     *
     * @param  int  $id  identifiant de la facture
     * @return Response|JsonResponse
     */
    public function generatePdf(int $id)
    {
        try {
            $facture = Facture::with([
                'lignes',
                'typeFacture',
                'derniereNormalisation',
                'client.clientMoral',
                'client.clientPhysique',
                'client.adresseClient',
                'justificatif.emetteur',
                'justificatif.destinataire'
            ])->findOrFail($id);

            $configuration = DgiConfiguration::active()->first();
            $paramGeneraux = \App\Models\ParametreGeneral::first();
            $normalisation = $facture->derniereNormalisation;

            // Informations client
            $client = $facture->client;
            $nomClient = null;
            if ($client) {
                if ($client->clientMoral && !empty($client->clientMoral->raison_sociale)) {
                    $nomClient = $client->clientMoral->raison_sociale;
                } elseif ($client->clientPhysique) {
                    $nomClient = trim(($client->clientPhysique->nom ?? '') . ' ' . ($client->clientPhysique->prenoms ?? ''));
                }
            }
            if (!$nomClient && $facture->justificatif?->destinataire) {
                $nomClient = $facture->justificatif->destinataire->nom_complet ?? null;
            }

            $ifuClient = $client?->ifu ?? '';

            $adresseClient = '';
            if ($client?->adresseClient) {
                $adr = $client->adresseClient;
                $parts = array_filter([$adr->adresse_principale, $adr->adresse_residentielle, $adr->quartier, $adr->ville]);
                $adresseClient = implode(' - ', $parts);
            }

            // QR Code DGI : utilise la chaîne qr_code attribuée par la DGI (ou code_meccef_dgi)
            $qrCodeDataUri = '';
            if ($normalisation && ($normalisation->qr_code || $normalisation->code_meccef_dgi)) {
                $qrContent = $normalisation->qr_code ?: $normalisation->code_meccef_dgi;
                $qrCodeDataUri = app(\App\Services\QrCodeService::class)->svgDataUri($qrContent, 100);
            }

            // Montant en lettres
            $totalTtc = (float) $facture->montant_total;
            $montantEnLettres = '';
            try {
                $formatter = new \NumberFormatter('fr', \NumberFormatter::SPELLOUT);
                $montantEnLettres = $formatter->format((int) round($totalTtc));
            } catch (\Exception $e) {
                $montantEnLettres = (string) round($totalTtc);
            }

            // Caissière / Opérateur
            $caissiere = null;
            if ($facture->created_by) {
                $caissiere = \App\Models\User::find($facture->created_by)?->name;
            }
            if (!$caissiere && auth()->check()) {
                $caissiere = auth()->user()->name;
            }
            if (!$caissiere) {
                $caissiere = 'Sylvie Chantal AHIMIHOUE';
            }

            // Récapitulatif ventilé par groupe de taxe
            $groupesTaxes = [];
            foreach ($facture->lignes as $ligne) {
                $grp = strtoupper((string) ($ligne->tax_group ?: 'F'));
                $taux = (float) ($ligne->taux_tva ?? 0);
                if (!isset($groupesTaxes[$grp])) {
                    $groupesTaxes[$grp] = [
                        'groupe' => $grp,
                        'taux' => $taux,
                        'ht' => 0.0,
                        'taxe' => 0.0,
                        'ttc' => 0.0,
                    ];
                }
                $groupesTaxes[$grp]['ht'] += (float) ($ligne->montant_ht ?? 0);
                $groupesTaxes[$grp]['taxe'] += (float) ($ligne->montant_tva ?? 0);
                $groupesTaxes[$grp]['ttc'] += (float) ($ligne->montant_ttc ?? 0);
            }
            ksort($groupesTaxes);

            // Date et heure DGI
            $dgiDt = $normalisation?->dgi_datetime ?? ($normalisation?->confirmed_at ? $normalisation->confirmed_at->format('d/m/Y H:i:s') : null);
            $dateDgi = '-';
            $heureDgi = '-';
            if ($dgiDt) {
                $parts = explode(' ', trim($dgiDt));
                $dateDgi = $parts[0] ?? '-';
                $heureDgi = $parts[1] ?? '-';
            }

            $pdf = Pdf::loadView('pdf.facture_normalisee', compact(
                'facture',
                'configuration',
                'paramGeneraux',
                'normalisation',
                'nomClient',
                'ifuClient',
                'adresseClient',
                'qrCodeDataUri',
                'montantEnLettres',
                'caissiere',
                'groupesTaxes',
                'dateDgi',
                'heureDgi'
            ))->setPaper('a4', 'portrait');

            $filename = 'facture_' . str_replace(['/', '\\'], '_', (string) $facture->reference) . '.pdf';

            Log::info("PDF de la facture {$facture->reference} généré avec succès.");

            return $pdf->download($filename);

        } catch (\Exception $e) {
            Log::error('Erreur génération PDF facture: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du PDF de la facture.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(FactureRequest $request, int $id): JsonResponse
    {
        $justificatif = Justificatif::findOrFail($id);

        $validatedData = $request->validated();

        $data = [
            'justificatif' => $validatedData['justificatif'],
            'facture' => $validatedData['facture'],
        ];

        // Appeler le service pour mettre à jour le justificatif avec les données validées
        $justificatif = $this->justificatifService->saveJustificatif($data, $justificatif);

        Log::info("Facture avec JustificatifId $id mise à jour avec succès.");

        return response()->json([
            'success' => true,
            'message' => 'Facture mise à jour avec succès.',
            'data' => new FactureResource($justificatif),
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        $justificatif = Justificatif::findOrFail($id);

        $justificatif->facture->delete();
        $justificatif->delete();

        Log::info("Facture avec JustificatifId $id supprimée avec succès.");

        return response()->json([
            'success' => true,
            'message' => 'Facture supprimée avec succès.',
        ], 200);
    }

    /**
     * Supprime définitivement une facture (force delete).
     */
    public function destroyPermanent(int $id): JsonResponse
    {
        $justificatif = Justificatif::onlyTrashed()->findOrFail($id);

        $justificatif->facture()->onlyTrashed()->forceDelete();

        // Supprimer définitivement le fichier s'il existe
        optional($justificatif->fichier, static fn ($fichier) => Storage::disk('public')->delete($fichier));

        $justificatif->forceDelete();

        Log::info("Facture avec JustificatifId $id supprimé définitivement.");

        return response()->json([
            'success' => true,
            'message' => 'Facture définitivement supprimé avec succès.',
        ], 200);
    }

    /**
     * Restaure une facture supprimée (soft-deleted).
     */
    public function restore(int $id): JsonResponse
    {
        $justificatif = Justificatif::onlyTrashed()->findOrFail($id);

        $justificatif->restore();

        // Restaurer le fichier du justificatif depuis la corbeille s'il existe
        Storage::exists($oldFilePath = 'public/caisse/justificatifs/trash/'.basename($justificatif->fichier)) &&
        Storage::move($oldFilePath, 'public/caisse/justificatifs/'.basename($justificatif->fichier));

        $justificatif->facture()->onlyTrashed()->restore();

        Log::info("Facture avec JustificatifId $id restauré avec succès.");

        return response()->json([
            'success' => true,
            'message' => 'Facture restauré avec succès.',
            'data' => new FactureResource($justificatif),
        ], 200);
    }
}