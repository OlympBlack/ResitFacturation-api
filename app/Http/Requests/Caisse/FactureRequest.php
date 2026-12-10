<?php

namespace App\Http\Requests\Caisse;

use Illuminate\Foundation\Http\FormRequest;

/**
 * @OA\Schema(
 *     schema="FactureRequest",
 *     title="FactureRequest",
 *     description="Requête pour créer ou mettre à jour une facture avec un justificatif.",
 *     type="object",
 *     required={"facture", "facture.type_facture", "facture.montant_ht", "facture.tva", "facture.montant_ttc", "facture.montant_total", "facture.montant_restant", "facture.date_emission"},
 *     @OA\Property(
 *         property="justificatif",
 *         type="object",
 *         description="Justificatif associé à la facture",
 *         @OA\Property(
 *             property="numero",
 *             type="string",
 *             maxLength=255,
 *             example="F-2025-001",
 *             description="Numéro du justificatif"
 *         ),
 *         @OA\Property(
 *             property="source",
 *             type="string",
 *             enum={"interne", "externe"},
 *             example="externe",
 *             description="Source du justificatif"
 *         ),
 *         @OA\Property(
 *             property="type",
 *             type="string",
 *             example="facture",
 *             description="Type du justificatif"
 *         ),
 *         @OA\Property(
 *             property="montant",
 *             type="number",
 *             format="float",
 *             example=5000.75,
 *             description="Montant du justificatif"
 *         ),
 *         @OA\Property(
 *             property="date",
 *             type="string",
 *             format="date",
 *             example="2025-04-18",
 *             description="Date du justificatif"
 *         ),
 *         @OA\Property(
 *             property="mode_paiement",
 *             type="string",
 *             maxLength=255,
 *             example="virement",
 *             description="Mode de paiement du justificatif"
 *         ),
 *         @OA\Property(
 *             property="fichier",
 *             type="string",
 *             format="binary",
 *             description="Fichier attaché au justificatif"
 *         ),
 *         @OA\Property(
 *             property="description",
 *             type="string",
 *             maxLength=255,
 *             example="Paiement de la facture F-2025-001",
 *             description="Description du justificatif"
 *         ),
 *         @OA\Property(
 *             property="emetteur_type",
 *             type="string",
 *             enum={"agent", "client"},
 *             example="client",
 *             description="Type d'émetteur du justificatif"
 *         ),
 *         @OA\Property(
 *             property="emetteur_id",
 *             type="integer",
 *             example=1,
 *             description="Identifiant de l'émetteur"
 *         ),
 *         @OA\Property(
 *             property="nom_emetteur",
 *             type="string",
 *             maxLength=255,
 *             example="John Doe",
 *             description="Nom de l'émetteur du justificatif"
 *         ),
 *         @OA\Property(
 *             property="destinataire_type",
 *             type="string",
 *             enum={"agent", "client"},
 *             example="agent",
 *             description="Type de destinataire du justificatif"
 *         ),
 *         @OA\Property(
 *             property="destinataire_id",
 *             type="integer",
 *             example=2,
 *             description="Identifiant du destinataire"
 *         ),
 *         @OA\Property(
 *             property="nom_destinataire",
 *             type="string",
 *             maxLength=255,
 *             example="Jane Smith",
 *             description="Nom du destinataire du justificatif"
 *         )
 *     ),
 *     @OA\Property(
 *         property="facture",
 *         type="object",
 *         required={"type_facture", "montant_ht", "tva", "montant_ttc", "montant_total", "montant_restant", "date_emission"},
 *         description="Données relatives à la facture",
 *         @OA\Property(
 *             property="reference",
 *             type="string",
 *             maxLength=255,
 *             example="F-2025-001",
 *             description="Référence de la facture"
 *         ),
 *         @OA\Property(
 *             property="type_facture",
 *             type="string",
 *             maxLength=255,
 *             example="standard",
 *             description="Type de la facture"
 *         ),
 *         @OA\Property(
 *             property="type_facture_id",
 *             type="integer",
 *             description="ID du type de facture"
 *         ),
 *         @OA\Property(
 *             property="client_id",
 *             type="integer",
 *             description="ID du client"
 *         ),
 *         @OA\Property(
 *             property="exercice",
 *             type="integer",
 *             minimum=2000,
 *             maximum=2100,
 *             description="Année d'exercice"
 *         ),
 *         @OA\Property(
 *             property="objet",
 *             type="string",
 *             maxLength=255,
 *             example="Intitulé de la facture",
 *             description="Intitulé de la facture"
 *         ),
 *         @OA\Property(
 *             property="reference_origine",
 *             type="string",
 *             maxLength=24,
 *             description="Code MECeF/DGI de la facture d'origine (avoirs)"
 *         ),
 *         @OA\Property(
 *             property="montant_ht",
 *             type="number",
 *             format="float",
 *             example=5000.75,
 *             description="Montant hors taxes de la facture"
 *         ),
 *         @OA\Property(
 *             property="tva",
 *             type="number",
 *             format="float",
 *             example=1000.15,
 *             description="Montant de la TVA"
 *         ),
 *         @OA\Property(
 *             property="montant_ttc",
 *             type="number",
 *             format="float",
 *             example=6000.90,
 *             description="Montant toutes taxes comprises (TTC) de la facture"
 *         ),
 *         @OA\Property(
 *             property="remise",
 *             type="number",
 *             format="float",
 *             example=0,
 *             description="Remise éventuelle sur la facture"
 *         ),
 *         @OA\Property(
 *             property="montant_total",
 *             type="number",
 *             format="float",
 *             example=6000.90,
 *             description="Montant total après remise"
 *         ),
 *         @OA\Property(
 *             property="montant_acompte",
 *             type="number",
 *             format="float",
 *             example=0,
 *             description="Montant de l'acompte payé"
 *         ),
 *         @OA\Property(
 *             property="montant_restant",
 *             type="number",
 *             format="float",
 *             example=6000.90,
 *             description="Montant restant à payer"
 *         ),
 *         @OA\Property(
 *             property="date_emission",
 *             type="string",
 *             format="date",
 *             example="2025-04-18",
 *             description="Date d'émission de la facture"
 *         ),
 *         @OA\Property(
 *             property="date_echeance",
 *             type="string",
 *             format="date",
 *             description="Date d'échéance de la facture"
 *         )
 *     )
 * )
 */
class FactureRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        $isUpdate = $this->isMethod('put') || $this->isMethod('patch');
        $isFactureController = request()->routeIs('factures.store') || request()->routeIs('factures.update');

        return $isFactureController
            ? array_merge($this->justificatifRules($isUpdate), $this->factureRules($isUpdate))
            : $this->factureRules($isUpdate);
    }

    /**
     * Règles de validation pour le justificatif.
     *
     * @param bool $isUpdate
     * @return array
     */
    private function justificatifRules(bool $isUpdate = false): array
    {
        $rules = [
            'justificatif' => ['array'],
            'justificatif.numero' => 'nullable|string|max:255|unique:justificatifs,numero,' . $this->route('justificatif'),
            'justificatif.source' => 'required|in:interne,externe',
            'justificatif.type' => 'required|string|max:255',
            'justificatif.montant' => 'required|numeric|min:0',
            'justificatif.date' => 'nullable|date',
            'justificatif.mode_paiement' => 'nullable|string|max:255',
            'justificatif.fichier' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx|max:2048',
            'justificatif.description' => 'nullable|string',
            'justificatif.emetteur_type' => 'nullable|string|max:255|in:agent,client',
            'justificatif.emetteur_id' => 'nullable|integer',
            'justificatif.nom_emetteur' => 'nullable|string|max:255',
            'justificatif.destinataire_type' => 'nullable|string|max:255|in:agent,client',
            'justificatif.destinataire_id' => 'nullable|integer',
            'justificatif.nom_destinataire' => 'nullable|string|max:255',
        ];

        return $this->applySometimes($rules, $isUpdate);
    }

    /**
     * Applique `sometimes` aux règles si c'est une mise à jour (PUT/PATCH).
     *
     * @param array $rules
     * @param bool $isUpdate
     * @return array
     */
    private function applySometimes(array $rules, bool $isUpdate): array
    {
        if (!$isUpdate) {
            return $rules;
        }

        return collect($rules)->mapWithKeys(function ($rule, $key) {
            if (is_string($rule)) {
                return [$key => str_replace('required', 'sometimes', $rule)];
            }
            return [$key => $rule];
        })->toArray();
    }

    /**
     * Règles de validation pour la facture.
     *
     * @param bool $isUpdate
     * @return array
     */
    private function factureRules(bool $isUpdate = false): array
    {
        $rules = [
            'facture' => ['array'],
            'facture.type_facture' => 'required|string|max:255',
            'facture.type_facture_id' => 'nullable|integer|exists:type_factures,id',
            'facture.client_id' => 'nullable|integer|exists:client_physiques,id',
            'facture.exercice' => 'nullable|integer|min:2000|max:2100',
            'facture.objet' => 'nullable|string|max:255',
            'facture.reference_origine' => 'nullable|string|max:24',
            'facture.montant_ht' => 'required|numeric|min:0',
            'facture.tva' => 'required|numeric|min:0|regex:/^\d+(\.\d{1,2})?$/',
            'facture.montant_ttc' => 'required|numeric|min:0',
            'facture.remise' => 'nullable|numeric|min:0',
            'facture.montant_total' => 'required|numeric|min:0',
            'facture.montant_acompte' => 'nullable|numeric|min:0',
            'facture.montant_restant' => 'required|numeric|min:0',
            'facture.date_emission' => 'required|date',
            'facture.date_echeance' => 'nullable|date|after_or_equal:facture.date_emission',
            'facture.lignes' => 'nullable|array',
            'facture.lignes.*.designation' => 'required_with:facture.lignes|string|max:255',
            'facture.lignes.*.unite' => 'nullable|string|max:50',
            'facture.lignes.*.quantite' => 'nullable|numeric|min:0',
            'facture.lignes.*.prix_unitaire' => 'required_with:facture.lignes|numeric|min:0',
            'facture.lignes.*.tax_group' => 'nullable|string|max:5',
            'facture.lignes.*.rubrique_code' => 'nullable|string|max:10',
            'facture.lignes.*.taux_tva' => 'nullable|numeric|min:0|max:100',
            'facture.lignes.*.source_paiement_id' => 'nullable|integer|exists:paiements,id',
            'facture.type_aib_id'  => 'nullable|integer|exists:types_aib,id',
            'facture.taux_aib'     => 'nullable|numeric|min:0|max:100',
            'facture.montant_aib'  => 'nullable|numeric|min:0',
        ];

        return $this->applySometimes($rules, $isUpdate);
    }

    /**
     * Prepare the data for validation.
     *
     * @return void
     */
    public function prepareForValidation(): void
    {
        $justificatifData = [];
        $factureData = [];

        // Ajouter `type` par défaut à justificatif
        $justificatifData['type'] = 'facture';

        // On ajoute les champs SEULEMENT s'ils existent dans la requête
        foreach ([
                     'numero', 'source', 'type', 'montant', 'date', 'mode_paiement', 'fichier',
                     'description', 'emetteur_type', 'emetteur_id', 'nom_emetteur',
                     'destinataire_type', 'destinataire_id', 'nom_destinataire'
                 ] as $field) {
            if ($this->has($field)) {
                $justificatifData[$field] = $this->input($field);
            }
        }

        foreach ([
                     'reference', 'type_facture', 'type_facture_id', 'client_id', 'exercice', 'objet',
                     'reference_origine', 'montant_ht', 'tva', 'montant_ttc',
                     'remise', 'montant_total', 'montant_acompte', 'montant_restant',
                     'date_emission', 'date_echeance', 'lignes',
                     'type_aib_id', 'taux_aib', 'montant_aib',
                 ] as $field) {
            if ($this->has($field)) {
                $factureData[$field] = $this->input($field);
            }
        }

        // On ne merge que si les tableaux ne sont pas vides
        $mergeData = [];
        if (!empty($justificatifData)) {
            $mergeData['justificatif'] = $justificatifData;
        }
        if (!empty($factureData)) {
            $mergeData['facture'] = $factureData;
        }

        // Dériver le libellé `type_facture` depuis `type_facture_id` s'il manque,
        // afin de fiabiliser le parcours direct depuis l'écran "Nouvelle facture".
        if (
            empty($mergeData['facture']['type_facture'])
            && !empty($mergeData['facture']['type_facture_id'])
        ) {
            $typeFacture = \App\Models\TypeFacture::find($mergeData['facture']['type_facture_id']);
            if ($typeFacture) {
                $mergeData['facture']['type_facture'] = $typeFacture->libelle ?: $typeFacture->code;
            }
        }

        $this->merge($mergeData);
    }
}