<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prix d'un tarif pour une unité (heure, km, pièce ou forfait). Une seule composante par unité.
 */
class TarifComposante extends Model
{
    use HasFactory;

    protected $fillable = [
        'tarif_id',
        'designation',
        'prix',
        'type_unite_id',
        'tri',
    ];

    protected function casts(): array
    {
        return [
            'tarif_id' => 'integer',
            'prix' => 'decimal:2',
            'type_unite_id' => 'integer',
            'tri' => 'integer',
        ];
    }

    public function tarif(): BelongsTo
    {
        return $this->belongsTo(Tarif::class);
    }

    public function typeUnite(): BelongsTo
    {
        return $this->belongsTo(TypeUnite::class);
    }
}
