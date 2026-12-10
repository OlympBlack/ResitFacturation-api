<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientPhysique extends Model
{
    protected $fillable = [
        'nom',
        'prenoms',
        'ifu',
        'email',
        'telephone',
        'adresse',
        'ville',
        'code_postal',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
    ];
}
