<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\GroupeFacturation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupeFacturationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum'])->except(['index']);
    }

    public function index(Request $request): JsonResponse
    {
        $query = GroupeFacturation::query()->orderBy('ordre')->orderBy('id');
        if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
            $query->where('actif', true);
        }

        $groupes = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des groupes de facturation récupérée avec succès.',
            'data' => $groupes,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:5|unique:groupes_facturation,code',
            'libelle' => 'required|string|max:255',
            'is_taxable' => 'boolean',
            'taux_tva' => 'nullable|numeric|min:0|max:100',
            'actif' => 'boolean',
            'ordre' => 'nullable|integer|min:0',
        ]);

        $data['taux_tva'] = $data['taux_tva'] ?? 0;
        $data['is_taxable'] = $data['is_taxable'] ?? false;
        $data['actif'] = $data['actif'] ?? true;
        $data['ordre'] = $data['ordre'] ?? 0;

        $groupe = GroupeFacturation::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Groupe de facturation créé avec succès.',
            'data' => $groupe,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $groupe = GroupeFacturation::findOrFail($id);

        $data = $request->validate([
            'code' => 'required|string|max:5|unique:groupes_facturation,code,'.$id,
            'libelle' => 'required|string|max:255',
            'is_taxable' => 'boolean',
            'taux_tva' => 'nullable|numeric|min:0|max:100',
            'actif' => 'boolean',
            'ordre' => 'nullable|integer|min:0',
        ]);

        $groupe->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Groupe de facturation mis à jour avec succès.',
            'data' => $groupe,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $groupe = GroupeFacturation::findOrFail($id);
        if (in_array(strtoupper($groupe->code), ['F', 'B'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Les groupes F et B ne peuvent pas être supprimés.',
            ], 422);
        }
        $groupe->delete();

        return response()->json([
            'success' => true,
            'message' => 'Groupe de facturation supprimé avec succès.',
        ]);
    }
}