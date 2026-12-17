<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Préparation de la facture d'une intervention : en-tête, forfait ou grille de tarifs, et personnel.
 * Les tarifs des véhicules, du matériel et des travaux sont portés par leurs propres lignes.
 *
 * `facturation_personnel` : null = non facturé, 1 = facturé, 2 = offert. Facturé ou offert sans
 * `tarif_personnel_id`, le personnel est au coût effectif.
 */
class InterventionFacturation extends Model
{
    use HasFactory;

    protected $fillable = [
        'intervention_id',
        'forfait',
        'montant_forfait',
        'designation_forfait',
        'tarif_grille_id',
        'tarif_personnel_id',
        'facturation_personnel',
        'debiteur',
        'reference_debiteur',
        'remarque',
        'compte_id',
        'delai_paiement',
    ];

    protected function casts(): array
    {
        return [
            'intervention_id' => 'integer',
            'forfait' => 'boolean',
            'montant_forfait' => 'decimal:2',
            'tarif_grille_id' => 'integer',
            'tarif_personnel_id' => 'integer',
            'facturation_personnel' => 'integer',
            'compte_id' => 'integer',
            'delai_paiement' => 'integer',
        ];
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function tarifGrille(): BelongsTo
    {
        return $this->belongsTo(TarifGrille::class);
    }

    public function tarifPersonnel(): BelongsTo
    {
        return $this->belongsTo(Tarif::class, 'tarif_personnel_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(InterventionFacturationPosition::class)->orderBy('id');
    }
}
