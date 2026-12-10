<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\ExerciceFacturation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExerciceFacturationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum'])->except(['index', 'show']);
    }

    public function index(Request $request): JsonResponse
    {
        $query = ExerciceFacturation::query()->orderByDesc('annee');

        if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
            $query->where('actif', true);
        }

        $exercices = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des exercices de facturation récupérée avec succès.',
            'data' => $exercices,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'annee' => 'required|integer|min:2000|max:2100|unique:exercices_facturation,annee',
            'libelle' => 'nullable|string|max:255',
            'actif' => 'boolean',
            'est_cloture' => 'boolean',
            'description' => 'nullable|string',
        ]);

        $data['libelle'] = $data['libelle'] ?: (string) $data['annee'];
        $data['actif'] = $data['actif'] ?? true;
        $data['est_cloture'] = $data['est_cloture'] ?? false;

        $exercice = ExerciceFacturation::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Exercice de facturation créé avec succès.',
            'data' => $exercice,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $exercice = ExerciceFacturation::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $exercice,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $exercice = ExerciceFacturation::findOrFail($id);

        $data = $request->validate([
            'annee' => 'required|integer|min:2000|max:2100|unique:exercices_facturation,annee,' . $id,
            'libelle' => 'nullable|string|max:255',
            'actif' => 'boolean',
            'est_cloture' => 'boolean',
            'description' => 'nullable|string',
        ]);

        $data['libelle'] = $data['libelle'] ?: (string) $data['annee'];

        $exercice->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Exercice de facturation mis à jour avec succès.',
            'data' => $exercice,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $exercice = ExerciceFacturation::findOrFail($id);
        $exercice->delete();

        return response()->json([
            'success' => true,
            'message' => 'Exercice de facturation supprimé avec succès.',
        ]);
    }
}