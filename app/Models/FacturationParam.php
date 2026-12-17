<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Valeurs proposées à la création d'une préparation de facture. Une seule ligne par SIS.
 */
class FacturationParam extends Model
{
    protected $fillable = [
        'montant_forfait',
        'delai_paiement',
        'tarif_grille_id',
        'compte_id',
        'ecriture_categorie_id',
    ];

    protected function casts(): array
    {
        return [
            'montant_forfait' => 'decimal:2',
            'delai_paiement' => 'integer',
            'tarif_grille_id' => 'integer',
            'compte_id' => 'integer',
            'ecriture_categorie_id' => 'integer',
        ];
    }
}
