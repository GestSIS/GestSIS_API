<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Facture émise pour une intervention. L'en-tête et les lignes sont copiés de la préparation.
 *
 * `statut` : -1 = annulée, 0 = émise, 1 = comptabilisée, 2 = payée, 3 = paiement comptabilisé.
 * `total` : somme des lignes facturées, sans les frais de rappel.
 */
class Facture extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero',
        'intervention_id',
        'total',
        'statut',
        'debiteur',
        'reference_debiteur',
        'remarque',
        'compte_id',
        'date_emission',
        'date_echeance',
        'date_comptabilisation',
        'date_paiement',
        'montant_paiement',
        'reference_paiement',
        'date_comptabilisation_paiement',
        'date_annulation',
    ];

    protected function casts(): array
    {
        return [
            'intervention_id' => 'integer',
            'total' => 'decimal:2',
            'statut' => 'integer',
            'compte_id' => 'integer',
            'date_emission' => 'date:Y-m-d',
            'date_echeance' => 'date:Y-m-d',
            'date_comptabilisation' => 'date:Y-m-d',
            'date_paiement' => 'date:Y-m-d',
            'montant_paiement' => 'decimal:2',
            'date_comptabilisation_paiement' => 'date:Y-m-d',
            'date_annulation' => 'date:Y-m-d',
        ];
    }

    /**
     * Facture complète, au format renvoyé par l'API pour une seule facture.
     */
    #[Scope]
    protected function avecDetail(Builder $query): Builder
    {
        return $query->with(['lignes', 'rappels', 'intervention:id,date_debut,objet,lieu']);
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class)->orderBy('tri');
    }

    public function rappels(): HasMany
    {
        return $this->hasMany(FactureRappel::class)->orderBy('date')->orderBy('id');
    }

    /**
     * Écriture créée à la comptabilisation de la facture.
     */
    public function ecriture(): HasOne
    {
        return $this->hasOne(Ecriture::class);
    }
}
