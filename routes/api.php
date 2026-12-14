<?php

use App\Http\Middleware\ApiTokenAuth;
use App\Models\CaisseArticle;
use App\Models\ClientMorale;
use App\Models\ClientPhysique;
use App\Models\DgiConfiguration;
use App\Models\ExerciceFacturation;
use App\Models\Facture;
use App\Models\FactureLigne;
use App\Models\FactureNormalisation;
use App\Models\GroupeFacturation;
use App\Models\TypeAib;
use App\Models\TypeFacture;
use App\Models\User;
use App\Services\Caisse\FactureCalculService;
use App\Services\Caisse\FactureNormalisationService;
use App\Services\QrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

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

if (! function_exists('rf_normaliser_lignes')) {
    /**
     * Normalise et calcule chaque ligne côté serveur (prix unitaire TTC).
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array<int, array<string, mixed>>
     */
    function rf_normaliser_lignes(array $lignes): array
    {
        $calcul = app(FactureCalculService::class);
        $groupes = GroupeFacturation::where('actif', true)->get()->keyBy(
            fn (GroupeFacturation $g) => strtoupper((string) $g->code)
        );

        $resultat = [];
        foreach (array_values($lignes) as $index => $ligne) {
            $taxGroup = strtoupper((string) ($ligne['tax_group'] ?? ''));
            if ($taxGroup === '') {
                $taxGroup = (float) ($ligne['taux_tva'] ?? 0) > 0 ? 'B' : 'F';
            }

            $groupe = $groupes->get($taxGroup);
            if ($groupe) {
                $taxGroup = strtoupper($groupe->code);
                $ligne['taux_tva'] = (float) $groupe->taux_tva;
            }

            $designation = $ligne['designation'] ?? null;
            if (! $designation && ! empty($ligne['designation_id'])) {
                $designation = CaisseArticle::find($ligne['designation_id'])?->nom;
            }

            $calculee = $calcul->construireLigne(
                designation: $designation ?: 'Ligne '.($index + 1),
                prixUnitaireTtc: (float) ($ligne['prix_unitaire'] ?? 0),
                quantite: (float) ($ligne['quantite'] ?? 1),
                tauxTva: isset($ligne['taux_tva']) ? (float) $ligne['taux_tva'] : null,
                taxGroup: $taxGroup ?: null,
                rubriqueCode: $ligne['rubrique_code'] ?? null,
                ordre: $index,
                unite: $ligne['unite'] ?? 'unité',
            );

            $calculee['tax_group'] = $taxGroup ?: ($calculee['tax_group'] ?? null);
            $resultat[] = $calculee;
        }

        return $resultat;
    }
}

if (! function_exists('rf_totaux_lignes')) {
    /**
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array{montant_ht: float, tva: float, montant_ttc: float, montant_total: float, montant_restant: float}
     */
    function rf_totaux_lignes(array $lignes): array
    {
        return app(FactureCalculService::class)->calculerTotaux($lignes);
    }
}

if (! function_exists('rf_titre_facture')) {
    /**
     * Titre affiché : FACTURE, FACTURE NORMALISÉE ou FACTURE D'AVOIR.
     */
    function rf_titre_facture(Facture $facture): string
    {
        $normalisation = $facture->derniereNormalisation;
        $counters = (string) ($normalisation?->counters ?? '');
        $typeDgi = $facture->typeFacture?->code_dgi ?? '';

        $isAvoir = $facture->statut === Facture::STATUT_ANNULEE
            || in_array($typeDgi, ['FA', 'EA'], true)
            || str_contains($counters, 'FA')
            || str_contains($counters, 'EA');

        $isNormalisee = ! $isAvoir
            && $normalisation?->statut === 'confirmee'
            && ! empty($normalisation?->code_meccef_dgi);

        if ($isAvoir) {
            return 'FACTURE D\'AVOIR';
        }

        return $isNormalisee ? 'FACTURE NORMALISÉE' : 'FACTURE';
    }
}

if (! function_exists('rf_normalisation_payload')) {
    /**
     * Sérialise une normalisation (avec QR SVG prêt à afficher).
     *
     * @return array<string, mixed>|null
     */
    function rf_normalisation_payload(?FactureNormalisation $normalisation): ?array
    {
        if (! $normalisation) {
            return null;
        }

        $qrSvg = '';
        $contenuQr = $normalisation->qr_code ?: $normalisation->code_meccef_dgi;
        if ($contenuQr) {
            try {
                $qrSvg = app(QrCodeService::class)->svgDataUri($contenuQr, 140);
            } catch (Throwable $e) {
                $qrSvg = '';
            }
        }

        return [
            'id' => $normalisation->id,
            'tentative' => $normalisation->tentative,
            'statut' => $normalisation->statut,
            'environnement' => $normalisation->environnement,
            'e_mcf_nim' => $normalisation->e_mcf_nim,
            'uid' => $normalisation->uid,
            'code_meccef_dgi' => $normalisation->code_meccef_dgi,
            'qr_code' => $normalisation->qr_code,
            'qr_svg' => $qrSvg,
            'counters' => $normalisation->counters,
            'dgi_datetime' => $normalisation->dgi_datetime,
            'error_code' => $normalisation->error_code,
            'error_desc' => $normalisation->error_desc,
            'confirmed_at' => $normalisation->confirmed_at,
        ];
    }
}

/* =====================================================================
   AUTHENTIFICATION (login uniquement, sans inscription)
   ===================================================================== */
Route::post('auth/login', function (Request $request) {
    $credentials = $request->validate([
        'email' => 'required|email',
        'password' => 'required|string',
    ]);

    $user = User::where('email', $credentials['email'])->first();

    if (! $user || ! Hash::check($credentials['password'], $user->password)) {
        return response()->json([
            'success' => false,
            'message' => 'Identifiants incorrects.',
        ], 401);
    }

    $plainToken = Str::random(60);
    $user->forceFill([
        'api_token' => hash('sha256', $plainToken),
    ])->save();

    return response()->json([
        'success' => true,
        'token' => $plainToken,
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ],
    ]);
});

Route::middleware(ApiTokenAuth::class)->group(function () {

Route::get('auth/me', function (Request $request) {
    $user = $request->user();

    return response()->json([
        'success' => true,
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ],
    ]);
});

Route::post('auth/logout', function (Request $request) {
    $user = $request->user();
    if ($user) {
        $user->forceFill(['api_token' => null])->save();
    }

    return response()->json([
        'success' => true,
        'message' => 'Déconnexion réussie.',
    ]);
});

/* =====================================================================
   TABLEAU DE BORD
   ===================================================================== */
Route::get('dashboard', function () {
    $factures = Facture::with(['typeFacture', 'derniereNormalisation'])->get();

    $normalisations = ['normalisee' => 0, 'non_normalisee' => 0, 'avoir' => 0];
    foreach ($factures as $facture) {
        if (rf_titre_facture($facture) === 'FACTURE D\'AVOIR') {
            $normalisations['avoir']++;
        } elseif ($facture->derniereNormalisation?->statut === 'confirmee') {
            $normalisations['normalisee']++;
        } else {
            $normalisations['non_normalisee']++;
        }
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
            'titre' => rf_titre_facture($f),
            'date_emission' => $f->date_emission?->toDateString(),
            'montant_ttc' => (float) $f->montant_ttc,
            'statut' => $f->statut,
            'statut_paiement' => $f->statut_paiement,
            'normalisation' => $f->derniereNormalisation?->statut,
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
            'normalisations' => $normalisations,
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
Route::get('types-aib', function (Request $request) {
    $query = TypeAib::query()->orderBy('ordre')->orderBy('id');

    if ($request->boolean('actifs_seulement') || $request->get('actif') === '1') {
        $query->where('actif', true);
    }

    return response()->json([
        'success' => true,
        'data' => $query->get(),
    ]);
});

Route::post('types-aib', function (Request $request) {
    $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

    $data = $request->validate([
        'code' => 'required|string|max:20|unique:types_aib,code',
        'libelle' => 'required|string|max:255',
        'taux' => 'required|numeric|min:0|max:100',
        'code_dgi' => 'nullable|string|max:5',
        'description' => 'nullable|string',
        'actif' => 'boolean',
        'par_defaut' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $data['code_dgi'] = $data['code_dgi'] ?? TypeAib::codeDgiPourTaux((float) $data['taux']);

    if (! empty($data['par_defaut'])) {
        TypeAib::query()->update(['par_defaut' => false]);
    }

    $type = TypeAib::create($data);

    return response()->json(['success' => true, 'message' => 'Type AIB créé.', 'data' => $type], 201);
});

Route::put('types-aib/{typeAib}', function (Request $request, TypeAib $typeAib) {
    $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

    $data = $request->validate([
        'code' => 'required|string|max:20|unique:types_aib,code,'.$typeAib->id,
        'libelle' => 'required|string|max:255',
        'taux' => 'required|numeric|min:0|max:100',
        'code_dgi' => 'nullable|string|max:5',
        'description' => 'nullable|string',
        'actif' => 'boolean',
        'par_defaut' => 'boolean',
        'ordre' => 'nullable|integer',
    ]);

    $data['code_dgi'] = $data['code_dgi'] ?? TypeAib::codeDgiPourTaux((float) $data['taux']);

    if (! empty($data['par_defaut'])) {
        TypeAib::where('id', '!=', $typeAib->id)->update(['par_defaut' => false]);
    }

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
    $factures = Facture::with(['typeFacture', 'typeAib', 'derniereNormalisation'])->latest('id')->get()->map(function (Facture $f) {
        return [
            'id' => $f->id,
            'reference' => $f->reference,
            'titre' => rf_titre_facture($f),
            'statut' => $f->statut,
            'statut_paiement' => $f->statut_paiement,
            'exercice' => $f->exercice,
            'objet' => $f->objet,
            'date_emission' => $f->date_emission?->toDateString(),
            'montant_ht' => (float) $f->montant_ht,
            'montant_ttc' => (float) $f->montant_ttc,
            'montant_total' => (float) $f->montant_total,
            'mode_paiement' => $f->mode_paiement,
            'typeFacture' => $f->typeFacture,
            'typeAib' => $f->typeAib,
            'normalisation' => rf_normalisation_payload($f->derniereNormalisation),
            'client' => rf_client_payload($f),
        ];
    });

    return response()->json(['success' => true, 'data' => $factures]);
});

// Détail d'une facture
Route::get('factures/{facture}', function (Facture $facture) {
    $facture->load(['typeFacture', 'typeAib', 'lignes', 'derniereNormalisation']);
    app(FactureCalculService::class)->synchroniserAib($facture);

    $exercice = ExerciceFacturation::where('annee', $facture->exercice)->first();

    $lignes = $facture->lignes->map(function (FactureLigne $l) {
        return [
            'id' => $l->id,
            'designation' => $l->designation,
            'unite' => $l->unite,
            'quantite' => (float) $l->quantite,
            'prix_unitaire' => (float) $l->prix_unitaire,
            'tax_group' => $l->tax_group,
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
            'titre' => rf_titre_facture($facture),
            'statut' => $facture->statut,
            'statut_paiement' => $facture->statut_paiement,
            'objet' => $facture->objet,
            'created_at' => $facture->created_at,
            'date_emission' => $facture->date_emission?->toDateString(),
            'date_echeance' => $facture->date_echeance?->toDateString(),
            'typeFacture' => $facture->typeFacture,
            'typeAib' => $facture->typeAib,
            'type_aib_id' => $facture->type_aib_id,
            'taux_aib' => (float) $facture->taux_aib,
            'montant_aib' => (float) $facture->montant_aib,
            'mode_paiement' => $facture->mode_paiement,
            'reference_origine' => $facture->reference_origine,
            'client' => rf_client_payload($facture),
            'exercice' => $exercice ? [
                'id' => $exercice->id,
                'annee' => $exercice->annee,
                'libelle' => $exercice->libelle,
                'periode' => $exercice->periode,
            ] : null,
            'lignes' => $lignes,
            'montant_ht' => (float) $facture->montant_ht,
            'tva' => (float) $facture->tva,
            'montant_ttc' => (float) $facture->montant_ttc,
            'montant_total' => (float) $facture->montant_total,
            'montant_ht_format' => rf_money($facture->montant_ht),
            'montant_tva_format' => rf_money($facture->tva),
            'montant_ttc_format' => rf_money($facture->montant_ttc),
            'frais_gestion_format' => rf_money($facture->frais_gestion),
            'derniereNormalisation' => rf_normalisation_payload($facture->derniereNormalisation),
            'normalisations' => $facture->normalisations()->orderByDesc('tentative')->get()->map(
                fn (FactureNormalisation $n) => rf_normalisation_payload($n)
            ),
        ],
    ]);
});

// Création d'une facture (multi-lignes ; mono-ligne accepté pour compatibilité)
Route::post('factures', function (Request $request) {
    $data = $request->validate([
        'reference' => 'nullable|string|max:255',
        'type_facture_id' => 'required|integer|exists:type_factures,id',
        'exercice_id' => 'nullable|integer|exists:exercices_facturation,id',
        'client_physique_id' => 'nullable|integer|exists:client_physiques,id',
        'client_moral_id' => 'nullable|integer|exists:client_morales,id',
        'designation_id' => 'nullable|integer|exists:caisse_articles,id',
        'quantite' => 'nullable|numeric|min:0.001',
        'prix_unitaire' => 'nullable|numeric|min:0',
        'libelle_ligne' => 'nullable|string',
        'taux_tva' => 'nullable|numeric|min:0|max:100',
        'objet' => 'nullable|string|max:255',
        'reference_origine' => 'nullable|string|max:24',
        'mode_paiement' => 'nullable|string|max:30',
        'type_aib_id' => 'nullable|integer|exists:types_aib,id',
        'taux_aib' => 'nullable|numeric|min:0|max:100',
        'date_emission' => 'nullable|date',
        'lignes' => 'nullable|array|min:1',
        'lignes.*.designation' => 'nullable|string|max:255',
        'lignes.*.designation_id' => 'nullable|integer|exists:caisse_articles,id',
        'lignes.*.unite' => 'nullable|string|max:50',
        'lignes.*.quantite' => 'nullable|numeric|min:0.001',
        'lignes.*.prix_unitaire' => 'nullable|numeric|min:0',
        'lignes.*.tax_group' => 'nullable|string|max:1',
        'lignes.*.taux_tva' => 'nullable|numeric|min:0|max:100',
        'lignes.*.rubrique_code' => 'nullable|string|max:10',
    ]);

    $lignesBrutes = $data['lignes'] ?? null;

    // Compatibilité mono-ligne (ancien formulaire).
    if (empty($lignesBrutes)) {
        if (empty($data['designation_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Au moins une ligne de facture est requise.',
            ], 422);
        }

        $article = CaisseArticle::findOrFail($data['designation_id']);
        $lignesBrutes = [[
            'designation' => $data['libelle_ligne'] ?? $article->nom,
            'unite' => 'unité',
            'quantite' => (float) ($data['quantite'] ?? 1),
            'prix_unitaire' => array_key_exists('prix_unitaire', $data) && $data['prix_unitaire'] !== null
                ? (float) $data['prix_unitaire']
                : (float) $article->montant,
            'tax_group' => $article->tax_group,
            'taux_tva' => $data['taux_tva'] ?? ($article->groupeFacturation?->taux_tva ?? 0),
        ]];
    }

    $lignes = rf_normaliser_lignes($lignesBrutes);
    $totaux = rf_totaux_lignes($lignes);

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

    $dateEmission = ! empty($data['date_emission'])
        ? Carbon::parse($data['date_emission'])->toDateString()
        : now()->toDateString();

    $reference = ($data['reference'] ?? null) ?: rf_next_reference($annee);

    // AIB : taux fourni, sinon taux du type AIB sélectionné.
    // Norme DGI : AIB calculé sur le montant HT et ajouté au net à payer (montant_total).
    $tauxAib = (float) ($data['taux_aib'] ?? 0);
    $typeAibId = $data['type_aib_id'] ?? null;
    if ($tauxAib <= 0 && $typeAibId) {
        $tauxAib = (float) (TypeAib::find($typeAibId)?->taux ?? 0);
    }
    $montantAib = $tauxAib > 0 ? round($totaux['montant_ht'] * $tauxAib / 100, 0) : 0;
    $montantTotal = round($totaux['montant_ttc'] + $montantAib, 2);

    $objetParDefaut = collect($lignes)->pluck('designation')->filter()->implode(', ');
    $modePaiement = $data['mode_paiement'] ?? 'espèce';

    $facture = Facture::create([
        'reference' => $reference,
        'exercice' => $annee,
        'statut' => Facture::STATUT_EMISEE,
        'statut_paiement' => Facture::STATUT_PAIEMENT_IMPAYE,
        'objet' => $data['objet'] ?? ($objetParDefaut ?: null),
        'type_facture_id' => $data['type_facture_id'],
        'client_id' => $clientId,
        'client_type' => $clientType,
        'reference_origine' => $data['reference_origine'] ?? null,
        'mode_paiement' => $modePaiement,
        'type_aib_id' => $typeAibId,
        'taux_aib' => $tauxAib,
        'montant_aib' => $montantAib,
        'montant_ht' => $totaux['montant_ht'],
        'tva' => $totaux['tva'],
        'montant_ttc' => $totaux['montant_ttc'],
        'remise' => 0,
        'montant_total' => $montantTotal,
        'montant_acompte' => 0,
        'montant_restant' => $montantTotal,
        'frais_gestion' => 0,
        'date_emission' => $dateEmission,
        'date_echeance' => Carbon::parse($dateEmission)->addDays(30)->toDateString(),
    ]);

    foreach ($lignes as $ligne) {
        $facture->lignes()->create($ligne);
    }

    return response()->json([
        'success' => true,
        'message' => 'Facture créée avec succès.',
        'data' => $facture->load(['typeFacture', 'typeAib', 'lignes']),
    ], 201);
});

// Suppression d'une facture
Route::delete('factures/{facture}', function (Facture $facture) {
    $facture->lignes()->delete();
    $facture->delete();

    return response()->json(['success' => true, 'message' => 'Facture supprimée.']);
});

// PDF de la facture (moteur DomPDF, format GESCANO)
Route::get('factures/{facture}/pdf', function (Facture $facture) {
    $facture->load(['typeFacture', 'typeAib', 'lignes', 'derniereNormalisation']);

    $configuration = DgiConfiguration::active()->first();
    $normalisation = $facture->derniereNormalisation;
    $client = rf_client_payload($facture);

    $nomClient = $client['client_moral']?->raison_sociale
        ?? trim(($client['client_physique']->nom ?? '').' '.($client['client_physique']?->prenoms ?? ''))
        ?: null;
    $ifuClient = $client['client_moral']?->ifu ?? $client['client_physique']?->ifu;
    $adresseClient = trim(
        ($client['client_moral']?->adresse ?? $client['client_physique']?->adresse ?? '').' '.
        ($client['client_moral']?->ville ?? $client['client_physique']?->ville ?? '')
    );

    $qrCodeDataUri = '';
    $contenuQr = $normalisation?->qr_code ?: $normalisation?->code_meccef_dgi;
    if ($contenuQr) {
        try {
            $qrCodeDataUri = app(QrCodeService::class)->svgDataUri($contenuQr, 100);
        } catch (Throwable $e) {
            $qrCodeDataUri = '';
        }
    }

    $totalTtc = (float) $facture->montant_total;
    try {
        $montantEnLettres = (new NumberFormatter('fr', NumberFormatter::SPELLOUT))->format((int) round($totalTtc));
    } catch (Throwable $e) {
        $montantEnLettres = (string) round($totalTtc);
    }

    $caissiere = $facture->created_by ? (User::find($facture->created_by)?->name) : null;
    $caissiere = $caissiere ?: (auth()->user()->name ?? 'Opérateur ResitFacturation');

    $groupesTaxes = [];
    foreach ($facture->lignes as $ligne) {
        $grp = strtoupper((string) ($ligne->tax_group ?: 'F'));
        if (! isset($groupesTaxes[$grp])) {
            $groupesTaxes[$grp] = [
                'groupe' => $grp,
                'taux' => (float) ($ligne->taux_tva ?? 0),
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

    $dgiDt = $normalisation?->dgi_datetime ?? ($normalisation?->confirmed_at?->format('d/m/Y H:i:s'));
    $dateDgi = '-';
    $heureDgi = '-';
    if ($dgiDt) {
        $parts = explode(' ', trim($dgiDt));
        $dateDgi = $parts[0] ?? '-';
        $heureDgi = $parts[1] ?? '-';
    }

    $titre = rf_titre_facture($facture);

    $pdf = Pdf::loadView('pdf.facture_normalisee', compact(
        'facture',
        'configuration',
        'normalisation',
        'nomClient',
        'ifuClient',
        'adresseClient',
        'qrCodeDataUri',
        'montantEnLettres',
        'caissiere',
        'groupesTaxes',
        'dateDgi',
        'heureDgi',
        'titre'
    ))->setPaper('a4', 'portrait');

    $filename = 'facture_'.str_replace(['/', '\\'], '_', (string) $facture->reference).'.pdf';

    return $pdf->download($filename);
});

/* =====================================================================
   NORMALISATION DGI (e-MCF)
   ===================================================================== */

Route::post('factures/{facture}/normaliser', function (Facture $facture) {
    try {
        $service = app(FactureNormalisationService::class);
        $normalisation = $service->normaliser($facture, auth()->id());
    } catch (RuntimeException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json([
        'success' => $normalisation->statut !== 'rejetee',
        'message' => match ($normalisation->statut) {
            'confirmee' => 'Facture normalisée avec succès.',
            'en_attente' => 'Facture soumise, en attente de confirmation.',
            'ecart_totaux' => 'Totaux incohérents avec la DGI : normalisation suspendue.',
            'erreur_reseau' => $normalisation->error_desc ?? 'DGI injoignable, réessayez plus tard.',
            default => $normalisation->error_desc ?? 'La normalisation a échoué.',
        },
        'data' => rf_normalisation_payload($normalisation),
    ], $normalisation->statut === 'confirmee' ? 200 : 422);
});

Route::post('factures/{facture}/confirmer', function (Facture $facture) {
    try {
        $service = app(FactureNormalisationService::class);
        $normalisation = $service->confirmerEnAttente($facture, auth()->id());
    } catch (RuntimeException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json([
        'success' => $normalisation->statut === 'confirmee',
        'message' => $normalisation->statut === 'confirmee'
            ? 'Facture confirmée auprès de la DGI.'
            : ($normalisation->error_desc ?? 'La confirmation a échoué.'),
        'data' => rf_normalisation_payload($normalisation),
    ], $normalisation->statut === 'confirmee' ? 200 : 422);
});

Route::post('factures/{facture}/annuler', function (Facture $facture) {
    try {
        $service = app(FactureNormalisationService::class);
        $normalisation = $service->annulerFactureNormalisee($facture, auth()->id());
    } catch (RuntimeException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json([
        'success' => true,
        'message' => 'Facture annulée avec succès (facture d\'avoir émise auprès de la DGI).',
        'data' => rf_normalisation_payload($normalisation),
    ]);
});

Route::post('factures/{facture}/annuler-attente', function (Facture $facture) {
    try {
        $service = app(FactureNormalisationService::class);
        $normalisation = $service->annulerEnAttente($facture, auth()->id());
    } catch (RuntimeException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json([
        'success' => true,
        'message' => 'Demande de facture annulée auprès de la DGI.',
        'data' => rf_normalisation_payload($normalisation),
    ]);
});

Route::get('factures/{facture}/normalisations', function (Facture $facture) {
    return response()->json([
        'success' => true,
        'data' => $facture->normalisations()->orderByDesc('tentative')->get()->map(
            fn (FactureNormalisation $n) => rf_normalisation_payload($n)
        ),
    ]);
});

Route::get('factures/{facture}/payload-dgi', function (Facture $facture) {
    $facture->load(['typeFacture', 'typeAib', 'lignes']);

    return response()->json([
        'success' => true,
        'data' => app(FactureNormalisationService::class)->construirePayload($facture, auth()->id()),
    ]);
});

Route::get('dgi/configuration', function () {
    $config = DgiConfiguration::active()->first();

    if (! $config) {
        return response()->json(['success' => false, 'message' => 'Aucune configuration DGI active.'], 404);
    }

    return response()->json([
        'success' => true,
        'data' => [
            'libelle' => $config->libelle,
            'environnement' => $config->environnement,
            'ifu' => $config->ifu,
            'nim' => $config->nim,
            'shop_name' => $config->shop_name,
            'shop_address' => $config->shop_address,
            'simulateur' => $config->estSimulateur(),
        ],
    ]);
});

});
