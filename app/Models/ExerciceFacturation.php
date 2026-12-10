<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExerciceFacturation extends Model
{
    protected $table = 'exercices_facturation';

    protected $fillable = [
        'annee',
        'libelle',
        'periode',
        'date_debut',
        'date_fin',
        'actif',
        'est_cloture',
        'description',
    ];

    protected $casts = [
        'annee' => 'integer',
        'date_debut' => 'date',
        'date_fin' => 'date',
        'actif' => 'boolean',
        'est_cloture' => 'boolean',
    ];
}
