<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TypeAib extends Model
{
    protected $table = 'types_aib';

    protected $fillable = [
        'code',
        'libelle',
        'taux',
        'code_dgi',
        'description',
        'actif',
        'par_defaut',
        'ordre',
    ];

    protected $casts = [
        'taux' => 'decimal:2',
        'actif' => 'boolean',
        'par_defaut' => 'boolean',
        'ordre' => 'integer',
    ];
}
