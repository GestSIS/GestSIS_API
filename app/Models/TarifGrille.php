<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grille de tarifs (ex : barème ECA Jura 2023). Une grille inactive n'est plus proposée.
 */
class TarifGrille extends Model
{
    use HasFactory;

    protected $fillable = [
        'designation',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'actif' => 'boolean',
        ];
    }

    public function tarifs(): HasMany
    {
        return $this->hasMany(Tarif::class)->orderBy('section')->orderBy('tri');
    }
}
