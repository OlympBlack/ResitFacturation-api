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

    /**
     * Code AIB attendu par l'e-MCF en fonction du taux appliqué.
     * Seuls les taux de 1 % (A) et 5 % (B) sont transmis à la DGI.
     */
    public static function codeDgiPourTaux(float $taux): ?string
    {
        return match (true) {
            abs($taux - 1.0) < 0.001 => 'A',
            abs($taux - 5.0) < 0.001 => 'B',
            default => null,
        };
    }
}
