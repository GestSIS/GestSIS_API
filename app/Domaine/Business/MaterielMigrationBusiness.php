<?php

namespace App\Domaine\Business;

use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Domaine\Exceptions\ArrayException;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Materiel;
use App\Models\MaterielType;
use App\Models\TypeUnite;
use Illuminate\Support\Facades\DB;

/**
 * Migration, matériel par matériel, de l'ancien matériel d'intervention (`materiels`)
 * vers les types de matériel ou les véhicules engagés. Temporaire : disparaît avec la
 * table `materiels`.
 *
 * Le statut de l'intervention n'est volontairement pas contrôlé : l'historique est imputé,
 * et le matériel n'entre pas dans l'imputation.
 */
class MaterielMigrationBusiness
{
    /**
     * Rattache les lignes d'un ancien matériel à un type existant. Un type pas encore
     * utilisé en intervention prend l'unité du matériel.
     *
     * @throws ArrayException si le type est déjà utilisé avec une autre unité
     */
    public static function migrerVersType(int $materielId, int $materielTypeId): void
    {
        DB::transaction(function () use ($materielId, $materielTypeId): void {
            $materiel = Materiel::findOrFail($materielId);
            $type = MaterielType::findOrFail($materielTypeId);
            $unitId = $materiel->type_unite_id ?? ImputationBusiness::UNITE_PIECE;

            if (
                $type->type_unite_id !== $unitId &&
                InterventionMateriel::where('materiel_type_id', $type->id)->exists()
            ) {
                $unit = TypeUnite::findOrFail($type->type_unite_id)->unite;
                throw new ArrayException([], "Ce type est déjà utilisé avec l'unité {$unit} : choisissez ou créez un autre type");
            }

            $type->update(['type_unite_id' => $unitId, 'disponible_intervention' => true]);
            self::repointerLignes($materiel->id, $type->id);
        });
    }

    /**
     * Crée un type et lui rattache les lignes d'un ancien matériel. L'unité choisie
     * l'emporte sur celle du matériel, ce qui permet de corriger une unité mal saisie.
     *
     * @param array{designation: string, materiel_categorie_id: int, type_unite_id: int} $nouveauType
     */
    public static function migrerVersNouveauType(int $materielId, array $nouveauType): void
    {
        DB::transaction(function () use ($materielId, $nouveauType): void {
            $materiel = Materiel::findOrFail($materielId);
            $type = MaterielTypeBusiness::createProduct([
                ...$nouveauType,
                'type' => MaterielTypeBusiness::TYPE_NONE,
                'est_numerote' => false,
                'est_attribuable' => false,
                'est_taillee' => false,
                'a_batterie' => false,
                'disponible_intervention' => true,
            ]);
            self::repointerLignes($materiel->id, $type->id);
        });
    }

    /**
     * Transforme les lignes d'un ancien matériel décrivant l'utilisation d'un véhicule en
     * engagement de ce véhicule. Les quantités s'ajoutent au champ choisi, quelle que soit
     * l'unité du matériel ; sans champ, elles ne sont pas conservées.
     *
     * @param 'heures_engagement'|'km'|null $champ
     */
    public static function migrerVersVehicule(int $materielId, int $vehiculeId, ?string $champ): void
    {
        DB::transaction(function () use ($materielId, $vehiculeId, $champ): void {
            $materiel = Materiel::findOrFail($materielId);

            foreach (InterventionMateriel::where('materiel_id', $materiel->id)->get() as $ligne) {
                $engagement = InterventionVehicule::firstOrCreate([
                    'intervention_id' => $ligne->intervention_id,
                    'vehicule_id' => $vehiculeId,
                ]);
                if ($champ !== null) {
                    $engagement->update([$champ => (float) $engagement->$champ + (float) $ligne->quantite]);
                }
                $ligne->delete();
            }
        });
    }

    /**
     * Une intervention n'a qu'une ligne par type : si elle existe déjà, les quantités s'additionnent.
     */
    private static function repointerLignes(int $materielId, int $materielTypeId): void
    {
        foreach (InterventionMateriel::where('materiel_id', $materielId)->get() as $ligne) {
            $existing = InterventionMateriel::where('intervention_id', $ligne->intervention_id)
                ->where('materiel_type_id', $materielTypeId)
                ->first();

            if ($existing === null) {
                $ligne->update(['materiel_id' => null, 'materiel_type_id' => $materielTypeId]);
            } else {
                $existing->increment('quantite', $ligne->quantite);
                $ligne->delete();
            }
        }
    }
}
