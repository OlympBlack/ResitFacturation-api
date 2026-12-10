<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\TypeAib;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TypeAibController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum'])->except(['index']);
    }

    /**
     * Liste des types AIB, avec filtre optionnel actifs_seulement.
     */
    public function index(Request $request): JsonResponse
    {
        $query = TypeAib::query()->orderBy('ordre');

        if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
            $query->where('actif', true);
        }

        $types = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des types AIB récupérée avec succès.',
            'data'    => $types,
        ]);
    }

    /**
     * Créer un nouveau type AIB.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'        => 'required|string|max:20|unique:types_aib,code',
            'libelle'     => 'required|string|max:255',
            'taux'        => 'required|numeric|min:0|max:100',
            'code_dgi'    => 'nullable|string|max:5',
            'description' => 'nullable|string',
            'actif'       => 'boolean',
            'par_defaut'  => 'boolean',
            'ordre'       => 'nullable|integer',
        ]);

        if (!empty($data['par_defaut'])) {
            TypeAib::query()->update(['par_defaut' => false]);
        }

        $typeAib = TypeAib::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Type AIB créé avec succès.',
            'data'    => $typeAib,
        ], 201);
    }

    /**
     * Mettre à jour un type AIB existant.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $typeAib = TypeAib::findOrFail($id);

        $data = $request->validate([
            'code'        => 'required|string|max:20|unique:types_aib,code,' . $id,
            'libelle'     => 'required|string|max:255',
            'taux'        => 'required|numeric|min:0|max:100',
            'code_dgi'    => 'nullable|string|max:5',
            'description' => 'nullable|string',
            'actif'       => 'boolean',
            'par_defaut'  => 'boolean',
            'ordre'       => 'nullable|integer',
        ]);

        if (!empty($data['par_defaut'])) {
            TypeAib::where('id', '!=', $id)->update(['par_defaut' => false]);
        }

        $typeAib->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Type AIB mis à jour avec succès.',
            'data'    => $typeAib,
        ]);
    }

    /**
     * Supprimer un type AIB.
     */
    public function destroy(int $id): JsonResponse
    {
        $typeAib = TypeAib::findOrFail($id);
        $typeAib->delete();

        return response()->json([
            'success' => true,
            'message' => 'Type AIB supprimé avec succès.',
        ]);
    }
}