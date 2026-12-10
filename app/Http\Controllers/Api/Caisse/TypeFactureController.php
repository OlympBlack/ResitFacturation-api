<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\TypeFacture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TypeFactureController extends Controller
{
    public function index(): JsonResponse
    {
        $types = TypeFacture::orderBy('ordre')->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des types de facture récupérée avec succès.',
            'data' => $types,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:type_factures,code',
            'libelle' => 'required|string|max:255',
            'code_dgi' => 'required|in:FV,EV,FA,EA',
            'description' => 'nullable|string',
            'taxable' => 'boolean',
            'rubriques' => 'nullable|array',
            'actif' => 'boolean',
            'ordre' => 'nullable|integer|min:0',
        ]);

        $type = TypeFacture::create($validated);

        Log::info("Type de facture créé : {$type->code}");

        return response()->json([
            'success' => true,
            'message' => 'Type de facture créé avec succès.',
            'data' => $type,
        ], 201);
    }

    public function show(TypeFacture $typeFacture): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Type de facture récupéré avec succès.',
            'data' => $typeFacture,
        ]);
    }

    public function update(Request $request, TypeFacture $typeFacture): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'sometimes|string|max:50|unique:type_factures,code,' . $typeFacture->id,
            'libelle' => 'sometimes|string|max:255',
            'code_dgi' => 'sometimes|in:FV,EV,FA,EA',
            'description' => 'nullable|string',
            'taxable' => 'boolean',
            'rubriques' => 'nullable|array',
            'actif' => 'boolean',
            'ordre' => 'nullable|integer|min:0',
        ]);

        $typeFacture->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Type de facture mis à jour avec succès.',
            'data' => $typeFacture,
        ]);
    }

    public function destroy(TypeFacture $typeFacture): JsonResponse
    {
        if ($typeFacture->factures()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Ce type est utilisé par des factures et ne peut pas être supprimé.',
            ], 409);
        }

        $typeFacture->delete();

        return response()->json([
            'success' => true,
            'message' => 'Type de facture supprimé avec succès.',
        ]);
    }
}