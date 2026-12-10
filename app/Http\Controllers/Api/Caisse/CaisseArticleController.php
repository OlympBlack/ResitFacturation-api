<?php

namespace App\Http\Controllers\Api\Caisse;

use App\Http\Controllers\Controller;
use App\Models\Caisse\CaisseArticle;
use App\Models\Caisse\GroupeFacturation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaisseArticleController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum'])->except(['index', 'show']);
    }

    public function index(Request $request): JsonResponse
    {
        $query = CaisseArticle::with('groupeFacturation')->orderBy('nom');

        if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
            $query->where('actif', true);
        }

        $articles = $query->get()->map(function ($article) {
            $tauxTva = $article->groupeFacturation ? (float) $article->groupeFacturation->taux_tva : 0.0;
            return [
                'id' => $article->id,
                'nom' => $article->nom,
                'montant' => (float) $article->montant,
                'tax_group' => $article->tax_group,
                'groupe_facturation_id' => $article->groupe_facturation_id,
                'groupe' => $article->groupeFacturation,
                'taux_tva' => $tauxTva,
                'actif' => (bool) $article->actif,
                'description' => $article->description,
                'libelle_complet' => sprintf('%s (%s)', $article->nom, strtoupper($article->tax_group)),
                'created_at' => $article->created_at,
                'updated_at' => $article->updated_at,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Liste des articles récupérée avec succès.',
            'data' => $articles,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'montant' => 'required|numeric|min:0',
            'tax_group' => 'nullable|string|max:5',
            'groupe_facturation_id' => 'nullable|integer|exists:groupes_facturation,id',
            'actif' => 'boolean',
            'description' => 'nullable|string',
        ]);

        // Si groupe_facturation_id est fourni mais pas tax_group (ou vice versa)
        if (!empty($data['groupe_facturation_id'])) {
            $groupe = GroupeFacturation::find($data['groupe_facturation_id']);
            if ($groupe) {
                $data['tax_group'] = $groupe->code;
            }
        } elseif (!empty($data['tax_group'])) {
            $groupe = GroupeFacturation::where('code', $data['tax_group'])->first();
            if ($groupe) {
                $data['groupe_facturation_id'] = $groupe->id;
            }
        }

        $data['tax_group'] = strtoupper($data['tax_group'] ?? 'B');
        $data['actif'] = $data['actif'] ?? true;

        $article = CaisseArticle::create($data)->load('groupeFacturation');

        return response()->json([
            'success' => true,
            'message' => 'Article créé avec succès.',
            'data' => $article,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $article = CaisseArticle::with('groupeFacturation')->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $article,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $article = CaisseArticle::findOrFail($id);

        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'montant' => 'required|numeric|min:0',
            'tax_group' => 'nullable|string|max:5',
            'groupe_facturation_id' => 'nullable|integer|exists:groupes_facturation,id',
            'actif' => 'boolean',
            'description' => 'nullable|string',
        ]);

        if (!empty($data['groupe_facturation_id'])) {
            $groupe = GroupeFacturation::find($data['groupe_facturation_id']);
            if ($groupe) {
                $data['tax_group'] = $groupe->code;
            }
        } elseif (!empty($data['tax_group'])) {
            $groupe = GroupeFacturation::where('code', $data['tax_group'])->first();
            if ($groupe) {
                $data['groupe_facturation_id'] = $groupe->id;
            }
        }

        if (isset($data['tax_group'])) {
            $data['tax_group'] = strtoupper($data['tax_group']);
        }

        $article->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Article mis à jour avec succès.',
            'data' => $article->load('groupeFacturation'),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $article = CaisseArticle::findOrFail($id);
        $article->delete();

        return response()->json([
            'success' => true,
            'message' => 'Article supprimé avec succès.',
        ]);
    }
}