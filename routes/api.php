<?php

use App\Models\CaisseArticle;
use App\Models\ClientMorale;
use App\Models\ClientPhysique;
use App\Models\ExerciceFacturation;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\FactureNormalisation;
use App\Models\GroupeFacturation;
use App\Models\TypeAib;
use App\Models\TypeFacture;
use App\Services\Caisse\FactureCalculService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* =====================================================================
   API Routes for ResitFacturation - Billing Module
   ===================================================================== */

if (! function_exists('rf_money')) {
    function rf_money($value): string
    {
        return number_format((float) $value, 0, ',', ' ');
    }
}

if (! function_exists('rf_client_payload')) {
    /**
     * Construit l'objet "client" attendu par le frontend.
     * Forme : { client_moral: {...}|null, client_physique: {...}|null }
     */
    function rf_client_payload(?Facture $facture): array
    {
        $payload = ['client_moral' => null, 'client_physique' => null];

        if (! $facture || ! $facture->client_id) {
            return $payload;
        }

        if ($facture->client_type === 'moral') {
            $payload['client_moral'] = ClientMorale::find($facture->client_id);
        } else {
            $payload['client_physique'] = ClientPhysique::find($facture->client_id);
        }

        return $payload;
    }
}

if (! function_exists('rf_next_reference')) {
    function rf_next_reference(?int $year = null): string
    {
        $year = $year ?: (int) date('Y');
        $count = Facture::where('exercice', $year)->count();

        return sprintf('FAC-%d-%04d', $year, $count + 1);
    }
}

if (! function_exists('rf_calcul_montants')) {
    /**
     * @return array{montant_ht: float, montant_tva: float, montant_ttc: float, frais_gestion: float}
     */
    function rf_calcul_montants(float $prixHt, float $quantite, float $tauxTva): array
    {
        $ht = round($prixHt * $quantite, 2);
        $tva = round($ht * $tauxTva / 100, 2);
        $ttc = round($ht + $tva, 2);
        $frais = round($ht * FactureCalculService::TAUX_FRAIS_GESTION_DEFAUT / 100, 2);

        return [
            'montant_ht' => $ht,
            'montant_tva' => $tva,
            'montant_ttc' => $ttc,
            'frais_gestion' => $frais,
        ];
    }
}

if (! function_exists('rf_normalize_client')) {
    /**
     * Normalise un client (physique ou morale) pour l'API unifiée.
     *
     * @return array{id: int, type: string, nom: string, telephone: ?string, ifu: ?string, email: ?string, ville: ?string, adresse: ?string, actif: bool}
     */
    function rf_normalize_client(string $type, $client): array
    {
        $isMorale = $type === 'morale';

        return [
            'id' => $client->id,
            'type' => $type,
            'nom' => $isMorale ? $client->raison_sociale : trim($client->nom.' '.($client->prenoms ?? '')),
            'telephone' => $client->telephone,
            'ifu' => $client->ifu,
            'email' => $client->email,
            'ville' => $client->ville,
            'adresse' => $client->adresse,
            'actif' => (bool) $client->actif,
        ];
    }
}

/* =====================================================================
   TABLEAU DE BORD
   ===================================================================== */
Route::get('dashboard', function () {
    $factures = Facture::with('typeFacture')->get();

    $paiement = ['paye' => 0, 'partiel' => 0, 'impaye' => 0];
    foreach ($factures as $facture) {
        $statut = $facture->statut_paiement ?: 'impaye';
        $paiement[$statut] = ($paiement[$statut] ?? 0) + 1;
    }

    $monthly = [];
    for ($i = 5; $i >= 0; $i--) {
        $start = now()->startOfMonth()->subMonths($i);
        $key = $start->format('Y-m');
        $total = $factures
            ->filter(fn (Facture $f) => optional($f->date_emission)->format('Y-m') === $key)
            ->sum('montant_ttc');
        $monthly[] = [
            'mois' => $start->format('m/Y'),
            'total' => (float) $total,
        ];
    }

    $recentes = $factures->sortByDesc('id')->take(5)->values()->map(function (Facture $f) {
        return [
            'id' => $f->id,
            'reference' => $f->reference,
            'date_emission' => $f->date_emission?->toDateString(),
            'montant_ttc' => (float) $f->montant_ttc,
            'statut_paiement' => $f->statut_paiement,
            'typeFacture' => $f->typeFacture,
            'client' => rf_client_payload($f),
        ];
    });

    return response()->json([
        'success' => true,
        'data' => [
            'totaux' => [
                'factures' => $factures->count(),
                'ca_ttc' => (float) $factures->sum('montant_ttc'),
                'ca_ht' => (float) $factures->sum('montant_ht'),
                'frais_gestion' => (float) $factures->sum('frais_gestion'),
                'clients' => ClientPhysique::count() + ClientMorale::count(),
                'articles' => CaisseArticle::count(),
                'normalisations' => FactureNormalisation::count(),
            ],
            'paiement' => $paiement,
            'monthly' => $monthly,
            'recentes' => $recentes,
        ],
    ]);
});

/* =====================================================================
   TYPES DE FACTURE
   ===================================================================== */
Route::get('type-factures', function () {
    return response()->json([
        'success' => true,
        'message' => 'Liste des types de facture récupérée avec succès.',
        'data' => TypeFacture::orderBy('ordre')->orderBy('id')->get(),
    ]);
});

Route::get('type-factures/{typeFacture}', function (TypeFacture $typeFacture) {
    return response()->json(['success' => true, 'data' => $typeFacture]);
});

Route::post('type-factures', function (Request $request) {
    $data = $request->validate([
        'code' => 'required|string|max:255',
        'libelle' => 'required|string|max:255',
        'code_dgi' => 'nullable|string|max:10',
        'description' => 'nullable|string',
        'taxable' => 'boolean',
        'actif' => 'boolean',
        'ordre' => 'nullable|integer',
        'rubriques' => 'nullable|array',
    ]);

    $type = TypeFacture::create($data);

    return response()->json(['success' => true, 'message' => 'Type créé.', 'data' => $type], 201);
});

Route::put('type-factures/{typeFacture}', function (Request $request, TypeFacture $typeFacture) {
    $data = $request->validate([
        'code' => 'required|string|max:255',
        'libelle' => 'required|string|max:255',
        'code_dgi' => 'nullable|string|max:10',
        'description' => 'nullable|string',
        'taxable' => 'boolean',
        'actif' => 'boolean',
        'ordre' => 'nullable|integer',
        'rubriques' => 'nullable|array',
    ]);

    $typeFacture->update($data);

    return response()->json(['success' => true, 'message' => 'Type mis à jour.', 'data' => $typeFacture]);
});

Route::delete('type-factures/{typeFacture}', function (TypeFacture $typeFacture) {
    $typeFacture->delete();

    return response()->json(['success' => true, 'message' => 'Type supprimé.']);
});

/* =====================================================================
   GROUPES DE FACTURATION
   ===================================================================== */
Route::get('groupes-factures', function () {
    return response()->json([
        'success' => true,
        'data' => GroupeFacturation::orderBy('ordre')->orderBy('id')->get(),
    ]);
});

Route::post('groupes-factures', function (Request $request) {
    $data = $request->validate([
        'code' => 'required|string|max:5',
        'libelle' => 'required|string|max:255',
        'description' => 'nullable|string',
        'is_taxable' => 'boolean',
        'taux_tva' => 'nullable|numeric',
        'actif' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $groupe = GroupeFacturation::create($data);

    return response()->json(['success' => true, 'message' => 'Groupe créé.', 'data' => $groupe], 201);
});

Route::put('groupes-factures/{groupeFacturation}', function (Request $request, GroupeFacturation $groupeFacturation) {
    $data = $request->validate([
        'code' => 'required|string|max:5',
        'libelle' => 'required|string|max:255',
        'description' => 'nullable|string',
        'is_taxable' => 'boolean',
        'taux_tva' => 'nullable|numeric',
        'actif' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $groupeFacturation->update($data);

    return response()->json(['success' => true, 'message' => 'Groupe mis à jour.', 'data' => $groupeFacturation]);
});

Route::delete('groupes-factures/{groupeFacturation}', function (GroupeFacturation $groupeFacturation) {
    $groupeFacturation->delete();

    return response()->json(['success' => true, 'message' => 'Groupe supprimé.']);
});

/* =====================================================================
   EXERCICES DE FACTURATION
   ===================================================================== */
Route::get('exercices-facturation', function () {
    return response()->json([
        'success' => true,
        'data' => ExerciceFacturation::orderByDesc('annee')->orderByDesc('id')->get(),
    ]);
});

Route::post('exercices-facturation', function (Request $request) {
    $data = $request->validate([
        'annee' => 'nullable|integer|min:2000|max:2100',
        'libelle' => 'nullable|string|max:255',
        'periode' => 'nullable|string|max:255',
        'date_debut' => 'nullable|date',
        'date_fin' => 'nullable|date',
        'actif' => 'boolean',
        'est_cloture' => 'boolean',
        'description' => 'nullable|string',
    ]);

    if (empty($data['annee'])) {
        $data['annee'] = ! empty($data['date_debut'])
            ? (int) date('Y', strtotime($data['date_debut']))
            : (int) date('Y');
    }

    $exercice = ExerciceFacturation::create($data);

    return response()->json(['success' => true, 'message' => 'Exercice créé.', 'data' => $exercice], 201);
});

Route::put('exercices-facturation/{exerciceFacturation}', function (Request $request, ExerciceFacturation $exerciceFacturation) {
    $data = $request->validate([
        'annee' => 'nullable|integer|min:2000|max:2100',
        'libelle' => 'nullable|string|max:255',
        'periode' => 'nullable|string|max:255',
        'date_debut' => 'nullable|date',
        'date_fin' => 'nullable|date',
        'actif' => 'boolean',
        'est_cloture' => 'boolean',
        'description' => 'nullable|string',
    ]);

    $exerciceFacturation->update($data);

    return response()->json(['success' => true, 'message' => 'Exercice mis à jour.', 'data' => $exerciceFacturation]);
});

Route::delete('exercices-facturation/{exerciceFacturation}', function (ExerciceFacturation $exerciceFacturation) {
    $exerciceFacturation->delete();

    return response()->json(['success' => true, 'message' => 'Exercice supprimé.']);
});

/* =====================================================================
   ARTICLES
   ===================================================================== */
Route::get('articles', function (Request $request) {
    $query = CaisseArticle::with('groupeFacturation')->orderBy('nom');

    if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
        $query->where('actif', true);
    }

    $articles = $query->get()->map(function (CaisseArticle $article) {
        $groupe = $article->groupeFacturation;

        return [
            'id' => $article->id,
            'nom' => $article->nom,
            'montant' => (float) $article->montant,
            'tax_group' => $article->tax_group,
            'groupe_facturation_id' => $article->groupe_facturation_id,
            'groupe' => $groupe,
            'groupeFacturation' => $groupe,
            'taux_tva' => $groupe ? (float) $groupe->taux_tva : 0.0,
            'actif' => (bool) $article->actif,
            'description' => $article->description,
            'libelle_complet' => sprintf('%s (%s)', $article->nom, strtoupper($article->tax_group ?? '')),
            'created_at' => $article->created_at,
            'updated_at' => $article->updated_at,
        ];
    });

    return response()->json(['success' => true, 'data' => $articles]);
});

Route::post('articles', function (Request $request) {
    $data = $request->validate([
        'nom' => 'required|string|max:255',
        'montant' => 'required|numeric|min:0',
        'tax_group' => 'nullable|string|max:5',
        'groupe_facturation_id' => 'nullable|integer|exists:groupes_facturation,id',
        'actif' => 'boolean',
        'description' => 'nullable|string',
    ]);

    if (! empty($data['groupe_facturation_id'])) {
        $groupe = GroupeFacturation::find($data['groupe_facturation_id']);
        if ($groupe) {
            $data['tax_group'] = $groupe->code;
        }
    } elseif (! empty($data['tax_group'])) {
        $groupe = GroupeFacturation::where('code', $data['tax_group'])->first();
        if ($groupe) {
            $data['groupe_facturation_id'] = $groupe->id;
        }
    }

    $data['tax_group'] = strtoupper($data['tax_group'] ?? 'B');
    $data['actif'] = $request->has('actif') ? $request->boolean('actif') : true;

    $article = CaisseArticle::create($data)->load('groupeFacturation');

    return response()->json(['success' => true, 'message' => 'Article créé.', 'data' => $article], 201);
});

Route::put('articles/{article}', function (Request $request, CaisseArticle $article) {
    $data = $request->validate([
        'nom' => 'required|string|max:255',
        'montant' => 'required|numeric|min:0',
        'tax_group' => 'nullable|string|max:5',
        'groupe_facturation_id' => 'nullable|integer|exists:groupes_facturation,id',
        'actif' => 'boolean',
        'description' => 'nullable|string',
    ]);

    if (! empty($data['groupe_facturation_id'])) {
        $groupe = GroupeFacturation::find($data['groupe_facturation_id']);
        if ($groupe) {
            $data['tax_group'] = $groupe->code;
        }
    } elseif (! empty($data['tax_group'])) {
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
        'message' => 'Article mis à jour.',
        'data' => $article->load('groupeFacturation'),
    ]);
});

Route::delete('articles/{article}', function (CaisseArticle $article) {
    $article->delete();

    return response()->json(['success' => true, 'message' => 'Article supprimé.']);
});

/* =====================================================================
   CLIENTS PHYSIQUES
   ===================================================================== */
Route::get('client-physiques', function () {
    return response()->json([
        'success' => true,
        'data' => ClientPhysique::orderBy('nom')->get(),
    ]);
});

Route::post('client-physiques', function (Request $request) {
    $data = $request->validate([
        'nom' => 'required|string|max:100',
        'prenoms' => 'nullable|string|max:100',
        'ifu' => 'nullable|string|max:50',
        'email' => 'nullable|email|max:255',
        'telephone' => 'nullable|string|max:50',
        'adresse' => 'nullable|string|max:255',
        'ville' => 'nullable|string|max:100',
        'code_postal' => 'nullable|string|max:20',
        'actif' => 'boolean',
    ]);

    $client = ClientPhysique::create($data);

    return response()->json(['success' => true, 'message' => 'Client créé.', 'data' => $client], 201);
});

Route::put('client-physiques/{clientPhysique}', function (Request $request, ClientPhysique $clientPhysique) {
    $data = $request->validate([
        'nom' => 'required|string|max:100',
        'prenoms' => 'nullable|string|max:100',
        'ifu' => 'nullable|string|max:50',
        'email' => 'nullable|email|max:255',
        'telephone' => 'nullable|string|max:50',
        'adresse' => 'nullable|string|max:255',
        'ville' => 'nullable|string|max:100',
        'code_postal' => 'nullable|string|max:20',
        'actif' => 'boolean',
    ]);

    $clientPhysique->update($data);

    return response()->json(['success' => true, 'message' => 'Client mis à jour.', 'data' => $clientPhysique]);
});

Route::delete('client-physiques/{clientPhysique}', function (ClientPhysique $clientPhysique) {
    $clientPhysique->delete();

    return response()->json(['success' => true, 'message' => 'Client supprimé.']);
});

/* =====================================================================
   CLIENTS MORAUX
   ===================================================================== */
Route::get('client-morales', function () {
    return response()->json([
        'success' => true,
        'data' => ClientMorale::orderBy('raison_sociale')->get(),
    ]);
});

Route::post('client-morales', function (Request $request) {
    $data = $request->validate([
        'raison_sociale' => 'required|string|max:255',
        'ifu' => 'nullable|string|max:50',
        'email' => 'nullable|email|max:255',
        'telephone' => 'nullable|string|max:50',
        'adresse' => 'nullable|string|max:255',
        'ville' => 'nullable|string|max:100',
        'code_postal' => 'nullable|string|max:20',
        'siret' => 'nullable|string|max:20',
        'actif' => 'boolean',
    ]);

    $client = ClientMorale::create($data);

    return response()->json(['success' => true, 'message' => 'Client créé.', 'data' => $client], 201);
});

Route::put('client-morales/{clientMorale}', function (Request $request, ClientMorale $clientMorale) {
    $data = $request->validate([
        'raison_sociale' => 'required|string|max:255',
        'ifu' => 'nullable|string|max:50',
        'email' => 'nullable|email|max:255',
        'telephone' => 'nullable|string|max:50',
        'adresse' => 'nullable|string|max:255',
        'ville' => 'nullable|string|max:100',
        'code_postal' => 'nullable|string|max:20',
        'siret' => 'nullable|string|max:20',
        'actif' => 'boolean',
    ]);

    $clientMorale->update($data);

    return response()->json(['success' => true, 'message' => 'Client mis à jour.', 'data' => $clientMorale]);
});

Route::delete('client-morales/{clientMorale}', function (ClientMorale $clientMorale) {
    $clientMorale->delete();

    return response()->json(['success' => true, 'message' => 'Client supprimé.']);
});

/* =====================================================================
   CLIENTS (LISTE UNIFIÉE PHYSIQUE + MORALE)
   ===================================================================== */
Route::get('clients', function (Request $request) {
    $type = $request->query('type');
    $clients = collect();

    if (! $type || $type === 'physique') {
        foreach (ClientPhysique::orderBy('nom')->get() as $client) {
            $clients->push(rf_normalize_client('physique', $client));
        }
    }

    if (! $type || $type === 'morale') {
        foreach (ClientMorale::orderBy('raison_sociale')->get() as $client) {
            $clients->push(rf_normalize_client('morale', $client));
        }
    }

    return response()->json([
        'success' => true,
        'data' => $clients->sortBy('nom')->values(),
    ]);
});

Route::post('clients', function (Request $request) {
    $type = $request->input('type', 'physique');

    if ($type === 'morale') {
        $data = $request->validate([
            'raison_sociale' => 'required|string|max:255',
            'telephone' => 'nullable|string|max:50',
            'ifu' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'ville' => 'nullable|string|max:100',
            'adresse' => 'nullable|string|max:255',
            'siret' => 'nullable|string|max:20',
            'actif' => 'boolean',
        ]);
        $data['actif'] = $request->has('actif') ? $request->boolean('actif') : true;
        $client = ClientMorale::create($data);
    } else {
        $type = 'physique';
        $data = $request->validate([
            'nom' => 'required|string|max:100',
            'prenoms' => 'nullable|string|max:100',
            'telephone' => 'nullable|string|max:50',
            'ifu' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'ville' => 'nullable|string|max:100',
            'adresse' => 'nullable|string|max:255',
            'actif' => 'boolean',
        ]);
        $data['actif'] = $request->has('actif') ? $request->boolean('actif') : true;
        $client = ClientPhysique::create($data);
    }

    return response()->json([
        'success' => true,
        'message' => 'Client créé avec succès.',
        'data' => rf_normalize_client($type, $client),
    ], 201);
});

Route::put('clients/{type}/{id}', function (Request $request, string $type, int $id) {
    if ($type === 'morale') {
        $client = ClientMorale::findOrFail($id);
        $data = $request->validate([
            'raison_sociale' => 'required|string|max:255',
            'telephone' => 'nullable|string|max:50',
            'ifu' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'ville' => 'nullable|string|max:100',
            'adresse' => 'nullable|string|max:255',
            'siret' => 'nullable|string|max:20',
            'actif' => 'boolean',
        ]);
    } else {
        $type = 'physique';
        $client = ClientPhysique::findOrFail($id);
        $data = $request->validate([
            'nom' => 'required|string|max:100',
            'prenoms' => 'nullable|string|max:100',
            'telephone' => 'nullable|string|max:50',
            'ifu' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'ville' => 'nullable|string|max:100',
            'adresse' => 'nullable|string|max:255',
            'actif' => 'boolean',
        ]);
    }

    $client->update($data);

    return response()->json([
        'success' => true,
        'message' => 'Client mis à jour.',
        'data' => rf_normalize_client($type, $client),
    ]);
});

Route::delete('clients/{type}/{id}', function (string $type, int $id) {
    if ($type === 'morale') {
        $client = ClientMorale::findOrFail($id);
    } else {
        $client = ClientPhysique::findOrFail($id);
    }

    $client->delete();

    return response()->json(['success' => true, 'message' => 'Client supprimé.']);
});

/* =====================================================================
   TYPES AIB
   ===================================================================== */
Route::get('types-aib', function () {
    return response()->json([
        'success' => true,
        'data' => TypeAib::orderBy('ordre')->orderBy('id')->get(),
    ]);
});

Route::post('types-aib', function (Request $request) {
    $data = $request->validate([
        'code' => 'required|string|max:20',
        'libelle' => 'required|string|max:255',
        'taux' => 'required|numeric',
        'code_dgi' => 'nullable|string|max:5',
        'description' => 'nullable|string',
        'actif' => 'boolean',
        'par_defaut' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $type = TypeAib::create($data);

    return response()->json(['success' => true, 'message' => 'Type AIB créé.', 'data' => $type], 201);
});

Route::put('types-aib/{typeAib}', function (Request $request, TypeAib $typeAib) {
    $data = $request->validate([
        'code' => 'required|string|max:20',
        'libelle' => 'required|string|max:255',
        'taux' => 'required|numeric',
        'code_dgi' => 'nullable|string|max:5',
        'description' => 'nullable|string',
        'actif' => 'boolean',
        'par_defaut' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $typeAib->update($data);

    return response()->json(['success' => true, 'message' => 'Type AIB mis à jour.', 'data' => $typeAib]);
});

Route::delete('types-aib/{typeAib}', function (TypeAib $typeAib) {
    $typeAib->delete();

    return response()->json(['success' => true, 'message' => 'Type AIB supprimé.']);
});

/* =====================================================================
   NORMALISATIONS DGI
   ===================================================================== */
Route::get('normalisations', function () {
    $normalisations = FactureNormalisation::with('facture')->latest('id')->get()->map(function ($n) {
        return [
            'id' => $n->id,
            'facture_id' => $n->facture_id,
            'tentative' => $n->tentative,
            'statut' => $n->statut,
            'code_meccef_dgi' => $n->code_meccef_dgi,
            'error_code' => $n->error_code,
            'error_desc' => $n->error_desc,
            'created_at' => $n->created_at,
            'facture' => $n->facture ? [
                'id' => $n->facture->id,
                'reference' => $n->facture->reference,
                'client' => rf_client_payload($n->facture),
            ] : null,
        ];
    });

    return response()->json(['success' => true, 'data' => $normalisations]);
});

/* =====================================================================
   FACTURES
   ===================================================================== */

// Numéro de référence suivant (doit précéder la route {id})
Route::get('factures/numero-suivant', function (Request $request) {
    $year = $request->query('exercice') ? (int) $request->query('exercice') : (int) date('Y');

    return response()->json(['success' => true, 'numero' => rf_next_reference($year)]);
});

// Calcul des montants (doit précéder la route {id})
Route::post('factures/calcul-montants', function (Request $request) {
    $data = $request->validate([
        'designation_id' => 'required|integer|exists:caisse_articles,id',
        'taux_tva' => 'nullable|numeric|min:0|max:100',
        'quantite' => 'nullable|numeric|min:0.001',
        'prix_unitaire' => 'nullable|numeric|min:0',
    ]);

    $article = CaisseArticle::findOrFail($data['designation_id']);
    $prixUnitaire = array_key_exists('prix_unitaire', $data) && $data['prix_unitaire'] !== null
        ? (float) $data['prix_unitaire']
        : (float) $article->montant;
    $montants = rf_calcul_montants(
        $prixUnitaire,
        (float) ($data['quantite'] ?? 1),
        (float) ($data['taux_tva'] ?? 0)
    );

    return response()->json(['success' => true, 'data' => $montants]);
});

// Liste des factures
Route::get('factures', function () {
    $factures = Facture::with('typeFacture')->latest('id')->get()->map(function (Facture $f) {
        return [
            'id' => $f->id,
            'reference' => $f->reference,
            'statut' => $f->statut,
            'statut_paiement' => $f->statut_paiement,
            'exercice' => $f->exercice,
            'objet' => $f->objet,
            'date_emission' => $f->date_emission?->toDateString(),
            'montant_ht' => (float) $f->montant_ht,
            'montant_ttc' => (float) $f->montant_ttc,
            'montant_total' => (float) $f->montant_total,
            'typeFacture' => $f->typeFacture,
            'client' => rf_client_payload($f),
        ];
    });

    return response()->json(['success' => true, 'data' => $factures]);
});

// Détail d'une facture
Route::get('factures/{facture}', function (Facture $facture) {
    $facture->load(['typeFacture', 'lignes', 'derniereNormalisation']);

    $exercice = ExerciceFacturation::where('annee', $facture->exercice)->first();

    $lignes = $facture->lignes->map(function (FactureLigne $l) {
        return [
            'id' => $l->id,
            'designation' => $l->designation,
            'unite' => $l->unite,
            'quantite' => (float) $l->quantite,
            'prix_unitaire' => (float) $l->prix_unitaire,
            'taux_tva' => (float) $l->taux_tva,
            'montant_ht' => (float) $l->montant_ht,
            'montant_tva' => (float) $l->montant_tva,
            'montant_ttc' => (float) $l->montant_ttc,
            'prix_ht_format' => rf_money($l->montant_ht),
            'montant_tva_format' => rf_money($l->montant_tva),
            'montant_ttc_format' => rf_money($l->montant_ttc),
        ];
    });

    return response()->json([
        'success' => true,
        'data' => [
            'id' => $facture->id,
            'reference' => $facture->reference,
            'statut' => $facture->statut,
            'statut_paiement' => $facture->statut_paiement,
            'objet' => $facture->objet,
            'created_at' => $facture->created_at,
            'date_emission' => $facture->date_emission?->toDateString(),
            'date_echeance' => $facture->date_echeance?->toDateString(),
            'typeFacture' => $facture->typeFacture,
            'client' => rf_client_payload($facture),
            'exercice' => $exercice ? [
                'id' => $exercice->id,
                'annee' => $exercice->annee,
                'libelle' => $exercice->libelle,
                'periode' => $exercice->periode,
            ] : null,
            'lignes' => $lignes,
            'montant_ht' => (float) $facture->montant_ht,
            'montant_ht_format' => rf_money($facture->montant_ht),
            'montant_tva_format' => rf_money($facture->tva),
            'montant_ttc_format' => rf_money($facture->montant_ttc),
            'frais_gestion_format' => rf_money($facture->frais_gestion),
            'derniereNormalisation' => $facture->derniereNormalisation,
        ],
    ]);
});

// Création d'une facture
Route::post('factures', function (Request $request) {
    $data = $request->validate([
        'reference' => 'nullable|string|max:255',
        'type_facture_id' => 'required|integer|exists:type_factures,id',
        'exercice_id' => 'nullable|integer|exists:exercices_facturation,id',
        'client_physique_id' => 'nullable|integer|exists:client_physiques,id',
        'client_moral_id' => 'nullable|integer|exists:client_morales,id',
        'designation_id' => 'required|integer|exists:caisse_articles,id',
        'quantite' => 'nullable|numeric|min:0.001',
        'prix_unitaire' => 'nullable|numeric|min:0',
        'libelle_ligne' => 'nullable|string',
        'taux_tva' => 'nullable|numeric|min:0|max:100',
        'objet' => 'nullable|string|max:255',
        'reference_origine' => 'nullable|string|max:24',
    ]);

    $article = CaisseArticle::findOrFail($data['designation_id']);

    $quantite = (float) ($data['quantite'] ?? 1);
    $tauxTva = (float) ($data['taux_tva'] ?? 0);
    $prixUnitaire = array_key_exists('prix_unitaire', $data) && $data['prix_unitaire'] !== null
        ? (float) $data['prix_unitaire']
        : (float) $article->montant;
    $montants = rf_calcul_montants($prixUnitaire, $quantite, $tauxTva);

    $clientType = null;
    $clientId = null;
    if (! empty($data['client_moral_id'])) {
        $clientType = 'moral';
        $clientId = $data['client_moral_id'];
    } elseif (! empty($data['client_physique_id'])) {
        $clientType = 'physique';
        $clientId = $data['client_physique_id'];
    }

    $annee = (int) date('Y');
    if (! empty($data['exercice_id'])) {
        $exercice = ExerciceFacturation::find($data['exercice_id']);
        if ($exercice) {
            $annee = (int) $exercice->annee;
        }
    }

    $reference = ($data['reference'] ?? null) ?: rf_next_reference($annee);

    $facture = Facture::create([
        'reference' => $reference,
        'exercice' => $annee,
        'statut' => 'emise',
        'statut_paiement' => 'impaye',
        'objet' => $data['objet'] ?? ($data['libelle_ligne'] ?? $article->nom),
        'type_facture_id' => $data['type_facture_id'],
        'client_id' => $clientId,
        'client_type' => $clientType,
        'reference_origine' => $data['reference_origine'] ?? null,
        'montant_ht' => $montants['montant_ht'],
        'tva' => $montants['montant_tva'],
        'montant_ttc' => $montants['montant_ttc'],
        'remise' => 0,
        'montant_total' => $montants['montant_ttc'],
        'montant_acompte' => 0,
        'montant_restant' => $montants['montant_ttc'],
        'frais_gestion' => $montants['frais_gestion'],
        'date_emission' => now()->toDateString(),
        'date_echeance' => now()->addDays(30)->toDateString(),
    ]);

    FactureLigne::create([
        'facture_id' => $facture->id,
        'rubrique_code' => null,
        'designation' => $data['libelle_ligne'] ?: $article->nom,
        'unite' => 'unité',
        'quantite' => $quantite,
        'prix_unitaire' => $prixUnitaire,
        'tax_group' => $article->tax_group,
        'montant_ht' => $montants['montant_ht'],
        'taux_tva' => $tauxTva,
        'montant_tva' => $montants['montant_tva'],
        'montant_ttc' => $montants['montant_ttc'],
        'ordre' => 0,
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Facture créée avec succès.',
        'data' => $facture->fresh(),
    ], 201);
});

// Suppression d'une facture
Route::delete('factures/{facture}', function (Facture $facture) {
    $facture->lignes()->delete();
    $facture->delete();

    return response()->json(['success' => true, 'message' => 'Facture supprimée.']);
});

// PDF (aperçu HTML imprimable, en attendant le moteur PDF)
Route::get('factures/{facture}/pdf', function (Facture $facture) {
    $facture->load(['typeFacture', 'lignes']);
    $client = rf_client_payload($facture);

    $clientNom = $client['client_moral']->raison_sociale
        ?? trim(($client['client_physique']->nom ?? '').' '.($client['client_physique']->prenoms ?? ''))
        ?: '-';

    $html = view('pdf.facture', [
        'facture' => $facture,
        'clientNom' => $clientNom,
        'money' => 'rf_money',
    ])->render();

    return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
});
