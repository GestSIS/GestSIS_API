<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Position ajoutée à la main dans une préparation : divers, rabais (prix négatif) ou information.
 * Les positions qui se suivent avec le même `titre` sont regroupées dessous.
 * Une information n'a ni quantité, ni unité, ni prix.
 */
class InterventionFacturationPosition extends Model
{
    use HasFactory;

    protected $fillable = [
        'intervention_facturation_id',
        'titre',
        'designation',
        'complement',
        'information',
        'quantite',
        'type_unite_id',
        'prix',
        'justificatif_path',
        'justificatif_filename',
    ];

    protected function casts(): array
    {
        return [
            'intervention_facturation_id' => 'integer',
            'information' => 'boolean',
            'quantite' => 'decimal:2',
            'type_unite_id' => 'integer',
            'prix' => 'decimal:2',
        ];
    }

    public function interventionFacturation(): BelongsTo
    {
        return $this->belongsTo(InterventionFacturation::class);
    }

    public function typeUnite(): BelongsTo
    {
        return $this->belongsTo(TypeUnite::class);
    }
}
