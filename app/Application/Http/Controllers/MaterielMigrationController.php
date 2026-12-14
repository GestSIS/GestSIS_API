<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Domaine\Business\MaterielMigrationBusiness;
use App\Models\InterventionMateriel;
use App\Models\Materiel;
use App\Models\MaterielType;
use App\Models\TypeUnite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Écran de migration de l'ancien matériel d'intervention. Temporaire : disparaît avec
 * la table `materiels`.
 */
class MaterielMigrationController extends Controller
{
    private const TYPES_EXCLUS = [MaterielTypeBusiness::TYPE_VEHICULE, MaterielTypeBusiness::TYPE_HANGAR];

    /**
     * Anciens matériels avec les interventions restant à migrer (les plus récentes en
     * premier), et types sélectionnables avec le nombre, la quantité totale et les
     * heures des lignes déjà rattachées.
     */
    public function index(): JsonResponse
    {
        $lignes = InterventionMateriel::nonMigrees()
            ->join('interventions', 'interventions.id', '=', 'intervention_materiel.intervention_id')
            ->orderByDesc('interventions.date_debut')
            ->toBase()
            ->get([
                'intervention_materiel.materiel_id',
                'intervention_materiel.quantite',
                'interventions.id',
                'interventions.date_debut',
                'interventions.objet',
                'interventions.statut',
            ])
            ->groupBy('materiel_id');

        $unites = TypeUnite::pluck('unite', 'id');

        $materiels = Materiel::orderBy('designation')
            ->get()
            ->map(function (Materiel $materiel) use ($lignes, $unites): array {
                $interventions = $lignes->get($materiel->id, collect())->map(fn (object $ligne): array => [
                    'id' => $ligne->id,
                    'date_debut' => $ligne->date_debut,
                    'objet' => $ligne->objet,
                    'statut' => (int) $ligne->statut,
                    'quantite' => (float) $ligne->quantite,
                ]);

                return [
                    'id' => $materiel->id,
                    'designation' => $materiel->designation,
                    'type_unite_id' => $materiel->type_unite_id,
                    'unite' => $unites[$materiel->type_unite_id ?? ImputationBusiness::UNITE_PIECE],
                    'statut' => $materiel->statut,
                    'nb_lignes' => $interventions->count(),
                    'quantite' => $interventions->sum('quantite'),
                    'interventions' => $interventions->values(),
                ];
            });

        $types = MaterielType::leftJoin('materiel_categories', 'materiel_categories.id', '=', 'materiel_types.materiel_categorie_id')
            ->whereNotIn('materiel_types.type', self::TYPES_EXCLUS)
            ->orderBy('materiel_types.designation')
            ->select([
                'materiel_types.id',
                'materiel_types.designation',
                'materiel_categories.designation as categorie',
                'materiel_types.materiel_categorie_id',
                'materiel_types.a_heures_utilisation',
                'materiel_types.disponible_intervention',
            ])
            ->selectSub(
                InterventionMateriel::whereColumn('materiel_type_id', 'materiel_types.id')->selectRaw('COUNT(*)'),
                'nb_lignes'
            )
            ->selectSub(
                InterventionMateriel::whereColumn('materiel_type_id', 'materiel_types.id')->selectRaw('COALESCE(SUM(quantite), 0)'),
                'quantite'
            )
            ->selectSub(
                InterventionMateriel::whereColumn('materiel_type_id', 'materiel_types.id')->selectRaw('COALESCE(SUM(heures_utilisation), 0)'),
                'heures_utilisation'
            )
            ->withCasts(['quantite' => 'float', 'heures_utilisation' => 'float'])
            ->get();

        return response()->json(['data' => ['materiels' => $materiels, 'types' => $types]]);
    }

    /**
     * Migre vers un type existant (`materiel_type_id`) ou à créer (`nouveau_type`).
     */
    public function migrer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'materiel_type_id' => [
                'nullable',
                'required_without:nouveau_type',
                'prohibits:nouveau_type',
                'integer',
                Rule::exists('materiel_types', 'id')->whereNotIn('type', self::TYPES_EXCLUS),
            ],
            'nouveau_type' => 'nullable|array',
            'nouveau_type.designation' => 'required_with:nouveau_type|string|min:1|max:255',
            'nouveau_type.materiel_categorie_id' => 'required_with:nouveau_type|integer|exists:materiel_categories,id',
            // Ce que comptent les quantités du matériel : des éléments ou des heures
            'champ' => ['required', Rule::in(['quantite', 'heures_utilisation'])],
        ]);

        if (isset($data['nouveau_type'])) {
            MaterielMigrationBusiness::migrerVersNouveauType($id, $data['nouveau_type'], $data['champ']);
        } else {
            MaterielMigrationBusiness::migrerVersType($id, $data['materiel_type_id'], $data['champ']);
        }

        return response()->json(null, 204);
    }

    /**
     * Migre un matériel décrivant l'utilisation d'un véhicule. Un véhicule supprimé est
     * accepté : il s'agit d'historique.
     */
    public function migrerVehicule(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'vehicule_id' => [
                'required',
                'integer',
                Rule::exists('articles', 'id')->where(fn ($query) => $query->whereIn(
                    'materiel_type_id',
                    MaterielType::where('type', MaterielTypeBusiness::TYPE_VEHICULE)->select('id')
                )),
            ],
            // null : seul l'engagement est conservé, pas les quantités
            'champ' => ['present', 'nullable', Rule::in(['heures_engagement', 'km'])],
        ]);

        MaterielMigrationBusiness::migrerVersVehicule($id, $data['vehicule_id'], $data['champ']);

        return response()->json(null, 204);
    }

    /**
     * Retire des interventions, imputées comprises, un matériel qui ne correspond à rien.
     */
    public function supprimerLignes(int $id): JsonResponse
    {
        Materiel::findOrFail($id);
        InterventionMateriel::where('materiel_id', $id)->delete();

        return response()->json(null, 204);
    }
}
