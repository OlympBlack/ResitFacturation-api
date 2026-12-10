<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TypeFacture extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'libelle',
        'code_dgi',
        'description',
        'taxable',
        'rubriques',
        'actif',
        'ordre',
    ];

    protected $casts = [
        'taxable' => 'boolean',
        'actif' => 'boolean',
        'rubriques' => 'array',
        'ordre' => 'integer',
    ];

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class, 'type_facture_id');
    }
}
