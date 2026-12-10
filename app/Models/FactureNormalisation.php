<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactureNormalisation extends Model
{
    protected $fillable = [
        'facture_id',
        'tentative',
        'environnement',
        'e_mcf_nim',
        'request_json',
        'response_json',
        'uid',
        'statut',
        'code_meccef_dgi',
        'qr_code',
        'counters',
        'dgi_datetime',
        'error_code',
        'error_desc',
        'confirmed_at',
        'user_id',
    ];

    protected $casts = [
        'tentative' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class, 'facture_id');
    }
}
