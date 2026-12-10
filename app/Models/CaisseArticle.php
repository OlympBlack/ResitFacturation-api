<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaisseArticle extends Model
{
    protected $fillable = [
        'nom',
        'montant',
        'tax_group',
        'groupe_facturation_id',
        'actif',
        'description',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
        'actif' => 'boolean',
    ];

    public function groupeFacturation(): BelongsTo
    {
        return $this->belongsTo(GroupeFacturation::class, 'groupe_facturation_id');
    }
}
