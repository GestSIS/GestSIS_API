<?php

namespace App\Domaine\Business;

use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Models\InterventionMateriel;
use App\Models\InterventionVehicule;
use App\Models\Materiel;
use App\Models\MaterielType;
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
     * Rattache les lignes d'un ancien matériel à un type existant.
     *
     * @param 'quantite'|'heures_utilisation' $champ ce que comptent les quantités du matériel
     */
    public static function migrerVersType(int $materielId, int $materielTypeId, string $champ): void
    {
        DB::transaction(function () use ($materielId, $materielTypeId, $champ): void {
            $materiel = Materiel::findOrFail($materielId);
            $type = MaterielType::findOrFail($materielTypeId);
            $type->update([
                'disponible_intervention' => true,
                'a_heures_utilisation' => $type->a_heures_utilisation || $champ === 'heures_utilisation',
            ]);
            self::repointerLignes($materiel->id, $type->id, $champ);
        });
    }

    /**
     * Crée un type et lui rattache les lignes d'un ancien matériel.
     *
     * @param array{designation: string, materiel_categorie_id: int} $nouveauType
     * @param 'quantite'|'heures_utilisation' $champ ce que comptent les quantités du matériel
     */
    public static function migrerVersNouveauType(int $materielId, array $nouveauType, string $champ): void
    {
        DB::transaction(function () use ($materielId, $nouveauType, $champ): void {
            $materiel = Materiel::findOrFail($materielId);
            $type = MaterielTypeBusiness::createProduct([
                ...$nouveauType,
                'type' => MaterielTypeBusiness::TYPE_NONE,
                'est_numerote' => false,
                'est_attribuable' => false,
                'est_taillee' => false,
                'a_batterie' => false,
                'disponible_intervention' => true,
                'a_heures_utilisation' => $champ === 'heures_utilisation',
            ]);
            self::repointerLignes($materiel->id, $type->id, $champ);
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
     * Une intervention n'a qu'une ligne par type : si elle existe déjà, les quantités et les
     * heures s'additionnent. Une ligne en heures compte un élément, leur nombre étant inconnu.
     */
    private static function repointerLignes(int $materielId, int $materielTypeId, string $champ): void
    {
        $inHours = $champ === 'heures_utilisation';

        foreach (InterventionMateriel::where('materiel_id', $materielId)->get() as $ligne) {
            $quantity = $inHours ? 1 : (float) $ligne->quantite;
            $hours = $inHours ? (float) $ligne->quantite : null;

            $existing = InterventionMateriel::where('intervention_id', $ligne->intervention_id)
                ->where('materiel_type_id', $materielTypeId)
                ->first();

            if ($existing === null) {
                $ligne->update([
                    'materiel_id' => null,
                    'materiel_type_id' => $materielTypeId,
                    'quantite' => $quantity,
                    'heures_utilisation' => $hours,
                ]);
            } else {
                $existing->update([
                    'quantite' => (float) $existing->quantite + $quantity,
                    'heures_utilisation' => $hours === null ? $existing->heures_utilisation : (float) $existing->heures_utilisation + $hours,
                ]);
                $ligne->delete();
            }
        }
    }
}
