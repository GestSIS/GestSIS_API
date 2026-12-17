<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'une facture : un montant ou une information. Les lignes d'un même véhicule, matériel ou
 * travail sont regroupées par leur clé, les positions qui se suivent par leur `titre`.
 *
 * - `section` : comme celle des tarifs, -1 = forfait ;
 * - `facturation` : null = information, 1 = facturé, 2 = offert ;
 * - `prix` : null = coût effectif ou information ;
 * - `total` : valeur de la ligne, même offerte.
 */
class FactureLigne extends Model
{
    use HasFactory;

    protected $fillable = [
        'facture_id',
        'tri',
        'section',
        'intervention_vehicule_id',
        'intervention_materiel_id',
        'travail_id',
        'titre',
        'designation',
        'complement',
        'quantite',
        'type_unite_id',
        'prix',
        'total',
        'facturation',
    ];

    /** Une ligne calculée, pas enregistrée, a ainsi les mêmes champs qu'une ligne lue en base. */
    protected $attributes = [
        'intervention_vehicule_id' => null,
        'intervention_materiel_id' => null,
        'travail_id' => null,
        'titre' => null,
        'complement' => null,
        'quantite' => null,
        'type_unite_id' => null,
        'prix' => null,
        'facturation' => null,
    ];

    protected function casts(): array
    {
        return [
            'facture_id' => 'integer',
            'tri' => 'integer',
            'section' => 'integer',
            'intervention_vehicule_id' => 'integer',
            'intervention_materiel_id' => 'integer',
            'travail_id' => 'integer',
            'quantite' => 'decimal:2',
            'type_unite_id' => 'integer',
            'prix' => 'decimal:2',
            'total' => 'decimal:2',
            'facturation' => 'integer',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class);
    }

    public function typeUnite(): BelongsTo
    {
        return $this->belongsTo(TypeUnite::class);
    }
}
