<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\Facture;
use App\Models\Caisse\FactureNormalisation;
use App\Services\Caisse\FactureNormalisationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class FactureNormalisationController extends Controller
{
    public function __construct(protected FactureNormalisationService $service)
    {
    }

    /**
     * Normalise (soumet + confirme) une facture auprès de la DGI.
     */
    public function normaliser(int $id): JsonResponse
    {
        $facture = Facture::with('lignes', 'client.clientMoral', 'client.clientPhysique', 'client.adresseClient', 'typeFacture')
            ->findOrFail($id);

        try {
            $normalisation = $this->service->normaliser($facture, auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        Log::info("Tentative de normalisation DGI pour la facture {$facture->id} : {$normalisation->statut}");

        return response()->json([
            'success' => $normalisation->statut !== 'rejetee',
            'message' => match ($normalisation->statut) {
                'confirmee' => 'Facture normalisée avec succès.',
                'en_attente' => 'Facture soumise, en attente de confirmation.',
                'ecart_totaux' => 'Totaux incohérents avec la DGI : normalisation suspendue.',
                default => $normalisation->error_desc ?? 'La normalisation a échoué.',
            },
            'data' => [
                'statut' => $normalisation->statut,
                'uid' => $normalisation->uid,
                'code_meccef_dgi' => $normalisation->code_meccef_dgi,
                'qr_code' => $normalisation->qr_code,
                'counters' => $normalisation->counters,
                'error_code' => $normalisation->error_code,
                'error_desc' => $normalisation->error_desc,
            ],
        ], $normalisation->statut === 'confirmee' ? 200 : 422);
    }

    /**
     * Confirme une facture restée en attente de finalisation auprès de la DGI.
     */
    public function confirmerEnAttente(int $id): JsonResponse
    {
        $facture = Facture::findOrFail($id);

        try {
            $normalisation = $this->service->confirmerEnAttente($facture, auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => $normalisation->statut === 'confirmee',
            'message' => $normalisation->statut === 'confirmee'
                ? 'Facture confirmée auprès de la DGI.'
                : ($normalisation->error_desc ?? 'La confirmation a échoué.'),
            'data' => [
                'statut' => $normalisation->statut,
                'uid' => $normalisation->uid,
                'code_meccef_dgi' => $normalisation->code_meccef_dgi,
                'qr_code' => $normalisation->qr_code,
                'counters' => $normalisation->counters,
            ],
        ], $normalisation->statut === 'confirmee' ? 200 : 422);
    }

    /**
     * Annule une facture déjà normalisée ou en attente.
     */
    public function annulerNormalisation(int $id): JsonResponse
    {
        $facture = Facture::findOrFail($id);

        try {
            $normalisation = $this->service->annulerFactureNormalisee($facture, auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Facture annulée avec succès (Facture d\'avoir émise auprès de la DGI).',
            'data' => [
                'statut' => $normalisation->statut,
                'uid' => $normalisation->uid,
                'code_meccef_dgi' => $normalisation->code_meccef_dgi,
                'counters' => $normalisation->counters,
                'qr_code' => $normalisation->qr_code,
                'dgi_datetime' => $normalisation->dgi_datetime,
            ],
        ]);
    }

    /**
     * Annule une facture encore en attente de finalisation auprès de la DGI.
     */
    public function annulerEnAttente(int $id): JsonResponse
    {
        $facture = Facture::findOrFail($id);

        try {
            $normalisation = $this->service->annulerEnAttente($facture, auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande de facture annulée auprès de la DGI.',
            'data' => [
                'statut' => $normalisation->statut,
                'uid' => $normalisation->uid,
            ],
        ]);
    }

    /**
     * Historique des tentatives de normalisation d'une facture.
     */
    public function historique(int $id): JsonResponse
    {
        $facture = Facture::findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Historique de normalisation récupéré avec succès.',
            'data' => $facture->normalisations()->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Prévisualise le payload qui serait envoyé à la DGI (sans appel réseau).
     */
    public function previsualiserPayload(int $id): JsonResponse
    {
        $facture = Facture::with('lignes', 'client.clientMoral', 'client.clientPhysique', 'client.adresseClient', 'typeFacture')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Payload DGI prévisualisé avec succès.',
            'data' => $this->service->construirePayload($facture),
        ]);
    }

    /**
     * Liste globale et paginée des tentatives de normalisation.
     */
    public function indexGlobal(): JsonResponse
    {
        $normalisations = \App\Models\Caisse\FactureNormalisation::with([
            'facture.client.clientMoral',
            'facture.client.clientPhysique',
        ])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Historique global des normalisations récupéré avec succès.',
            'data' => $normalisations,
        ]);
    }
}