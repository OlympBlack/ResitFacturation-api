<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientMorale extends Model
{
    protected $fillable = [
        'raison_sociale',
        'ifu',
        'email',
        'telephone',
        'adresse',
        'ville',
        'code_postal',
        'siret',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
    ];
}
