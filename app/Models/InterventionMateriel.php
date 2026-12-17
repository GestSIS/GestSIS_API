<?php

namespace App\Models;

use App\Domaine\Business\ImputationBusiness;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class InterventionMateriel extends Model
{
    use HasFactory;

    protected $table = 'intervention_materiel';
    protected $fillable = ['materiel_id', 'materiel_type_id', 'quantite', 'heures_utilisation'];
    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:2',
            'heures_utilisation' => 'decimal:2',
            'materiel_id' => 'integer',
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
     * Ajoute à chaque ligne `designation`, prise du type de matériel ou, pour une ligne pas
     * encore migrée, de l'ancien matériel, et `a_heures_utilisation`. Seul un ancien matériel
     * peut avoir une autre unité que la pièce (`type_unite_id`, `unite_abreviation`).
     */
    #[Scope]
    protected function avecDesignation(Builder $query): Builder
    {
        return $query
            ->leftJoin('materiel_types', 'materiel_types.id', '=', 'intervention_materiel.materiel_type_id')
            ->leftJoin('materiels', 'materiels.id', '=', 'intervention_materiel.materiel_id')
            ->leftJoin(
                'type_unites',
                'type_unites.id',
                '=',
                DB::raw('COALESCE(materiels.type_unite_id, ' . ImputationBusiness::UNITE_PIECE . ')')
            )
            ->orderBy('intervention_materiel.id')
            ->select([
                'intervention_materiel.*',
                DB::raw('COALESCE(materiel_types.designation, materiels.designation) as designation'),
                DB::raw('COALESCE(materiel_types.a_heures_utilisation, 0) as a_heures_utilisation'),
                'type_unites.id as type_unite_id',
                'type_unites.abreviation as unite_abreviation',
            ]);
    }

    /**
     * Lignes encore rattachées à un ancien matériel. La migration est terminée quand il
     * n'en reste aucune.
     */
    #[Scope]
    protected function nonMigrees(Builder $query): Builder
    {
        return $query->whereNotNull('intervention_materiel.materiel_id');
    }
}
