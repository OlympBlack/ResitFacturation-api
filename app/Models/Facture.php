<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Facture extends Model
{
    use SoftDeletes;

    public const STATUT_BROUILLON = 'brouillon';

    public const STATUT_EMISEE = 'emise';

    public const STATUT_ANNULEE = 'annulee';

    public const STATUT_PAIEMENT_IMPAYE = 'impaye';

    public const STATUT_PAIEMENT_PARTIEL = 'partiel';

    public const STATUT_PAIEMENT_PAYE = 'paye';

    protected $fillable = [
        'reference',
        'exercice',
        'statut',
        'statut_paiement',
        'objet',
        'type_facture_id',
        'client_id',
        'client_type',
        'reference_origine',
        'mode_paiement',
        'type_aib_id',
        'taux_aib',
        'montant_aib',
        'montant_ht',
        'tva',
        'montant_ttc',
        'remise',
        'montant_total',
        'montant_acompte',
        'montant_restant',
        'frais_gestion',
        'date_emission',
        'date_echeance',
    ];

    protected $casts = [
        'exercice' => 'integer',
        'taux_aib' => 'decimal:2',
        'montant_aib' => 'decimal:2',
        'montant_ht' => 'decimal:2',
        'tva' => 'decimal:2',
        'montant_ttc' => 'decimal:2',
        'remise' => 'decimal:2',
        'montant_total' => 'decimal:2',
        'montant_acompte' => 'decimal:2',
        'montant_restant' => 'decimal:2',
        'frais_gestion' => 'decimal:2',
        'date_emission' => 'date',
        'date_echeance' => 'date',
    ];

    public function typeFacture(): BelongsTo
    {
        return $this->belongsTo(TypeFacture::class, 'type_facture_id');
    }

    public function typeAib(): BelongsTo
    {
        return $this->belongsTo(TypeAib::class, 'type_aib_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class, 'facture_id')->orderBy('ordre');
    }

    public function normalisations(): HasMany
    {
        return $this->hasMany(FactureNormalisation::class, 'facture_id');
    }

    public function derniereNormalisation(): HasOne
    {
        return $this->hasOne(FactureNormalisation::class, 'facture_id')->latestOfMany('id');
    }

    public function clientPhysique(): BelongsTo
    {
        return $this->belongsTo(ClientPhysique::class, 'client_id');
    }

    public function clientMorale(): BelongsTo
    {
        return $this->belongsTo(ClientMorale::class, 'client_id');
    }
}
