<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tarif d'une grille (ex : véhicule lourd, motopompe), avec un prix par unité dans ses composantes.
 *
 * `section` : 0 = divers, 1 = personnel, 2 = véhicule, 3 = matériel, 4 = travail.
 */
class Tarif extends Model
{
    use HasFactory;

    protected $fillable = [
        'tarif_grille_id',
        'section',
        'designation',
        'tri',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'tarif_grille_id' => 'integer',
            'section' => 'integer',
            'tri' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public function tarifGrille(): BelongsTo
    {
        return $this->belongsTo(TarifGrille::class);
    }

    public function composantes(): HasMany
    {
        return $this->hasMany(TarifComposante::class)->orderBy('tri');
    }
}
