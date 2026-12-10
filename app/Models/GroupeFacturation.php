<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupeFacturation extends Model
{
    protected $table = 'groupes_facturation';

    protected $fillable = [
        'code',
        'libelle',
        'description',
        'is_taxable',
        'taux_tva',
        'actif',
        'ordre',
    ];

    protected $casts = [
        'is_taxable' => 'boolean',
        'taux_tva' => 'decimal:2',
        'actif' => 'boolean',
        'ordre' => 'integer',
    ];

    public function articles(): HasMany
    {
        return $this->hasMany(CaisseArticle::class, 'groupe_facturation_id');
    }
}
