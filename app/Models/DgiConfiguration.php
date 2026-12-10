<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Compte e-MCF (DGI) utilisé pour normaliser les factures.
 */
class DgiConfiguration extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'libelle',
        'environnement',
        'url_facturation',
        'url_information',
        'ifu',
        'nim',
        'token_chiffre',
        'shop_name',
        'shop_address',
        'simulateur',
        'actif',
    ];

    protected $hidden = ['token_chiffre'];

    protected $casts = [
        'token_chiffre' => 'encrypted',
        'simulateur' => 'boolean',
        'actif' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('actif', true);
    }

    /**
     * Le mode simulateur est actif si demandé explicitement ou si aucun jeton
     * n'est configuré (repli hors-ligne).
     */
    public function estSimulateur(): bool
    {
        return (bool) $this->simulateur || empty($this->token_chiffre);
    }
}
