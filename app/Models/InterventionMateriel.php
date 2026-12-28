<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InterventionMateriel extends Model
{
    use HasFactory;

    protected $table = 'intervention_materiel';
    protected $fillable = ['materiel_type_id', 'quantite', 'heures_utilisation'];
    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:2',
            'heures_utilisation' => 'decimal:2',
            'materiel_type_id' => 'integer',
            'intervention_id' => 'integer',
            'a_heures_utilisation' => 'boolean',
            'tarif_id' => 'integer',
            'facturation_quantite' => 'integer',
            'facturation_heures' => 'integer',
        ];
    }

    public function tarif()
    {
        return $this->belongsTo(Tarif::class);
    }

    /**
     * Ajoute à chaque ligne `designation` et `a_heures_utilisation`, pris du type de matériel.
     */
    #[Scope]
    protected function avecDesignation(Builder $query): Builder
    {
        return $query
            ->join('materiel_types', 'materiel_types.id', '=', 'intervention_materiel.materiel_type_id')
            ->orderBy('intervention_materiel.id')
            ->select([
                'intervention_materiel.*',
                'materiel_types.designation',
                'materiel_types.a_heures_utilisation',
            ]);
    }
}
