<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\TypeCompte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TypeCompteController extends Controller
{
    public function index(): JsonResponse
    {
        $types = TypeCompte::orderBy('ordre')->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des types de comptes récupérée avec succès.',
            'data' => $types,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:50|unique:type_comptes,code',
            'libelle' => 'required|string|max:255',
            'actif' => 'boolean',
        ]);

        $type = TypeCompte::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Type de compte créé avec succès.',
            'data' => $type,
        ], 201);
    }

    public function show(TypeCompte $typeCompte): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Type de compte récupéré avec succès.',
            'data' => $typeCompte,
        ]);
    }

    public function update(Request $request, TypeCompte $typeCompte): JsonResponse
    {
        $data = $request->validate([
            'code' => 'sometimes|string|max:50|unique:type_comptes,code,' . $typeCompte->id,
            'libelle' => 'sometimes|string|max:255',
            'actif' => 'sometimes|boolean',
        ]);

        $typeCompte->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Type de compte mis à jour avec succès.',
            'data' => $typeCompte,
        ]);
    }

    public function destroy(TypeCompte $typeCompte): JsonResponse
    {
        $typeCompte->delete();

        return response()->json([
            'success' => true,
            'message' => 'Type de compte supprimé avec succès.',
        ]);
    }

    public function indexAll(): JsonResponse
    {
        $types = TypeCompte::all();

        return response()->json([
            'success' => true,
            'message' => 'Liste complète des types de comptes récupérée avec succès.',
            'data' => $types,
        ]);
    }

    public function indexTrashed(): JsonResponse
    {
        $types = TypeCompte::onlyTrashed()->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des types de comptes supprimés récupérée avec succès.',
            'data' => $types,
        ]);
    }

    public function destroyPermanent(TypeCompte $typeCompte): JsonResponse
    {
        $typeCompte->forceDelete();

        return response()->json([
            'success' => true,
            'message' => 'Type de compte définitivement supprimé avec succès.',
        ]);
    }

    public function restore(TypeCompte $typeCompte): JsonResponse
    {
        $typeCompte->restore();

        return response()->json([
            'success' => true,
            'message' => 'Type de compte restauré avec succès.',
            'data' => $typeCompte,
        ]);
    }
}