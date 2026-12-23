<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\InterventionBusiness;
use App\Domaine\Exceptions\ArrayException;
use App\Models\Intervention;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InterventionController extends Controller
{

    public function index(Request $request)
    {
        $exercice_comptable_id = $request->input('exercice_comptable_id');
        $interventions = Intervention::where('exercice_comptable_id', $exercice_comptable_id)->get();
        return response()->json(['data' => $interventions]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date_debut' => 'required|date',
            'heure_debut' => 'required|date_format:H:i',
            'date_fin' => 'required|date|after_or_equal:date_debut',
            'heure_fin' => 'required|date_format:H:i',
            'lieu' => 'string|nullable',
            'objet' => 'string',
            'rapport_police' => 'boolean',
            'agent' => 'string|nullable',
            'degre' => 'integer|min:1|max:4',
            'sauve_personne' => 'integer|min:0',
            'sauve_animaux' => 'integer|min:0',
            'description' => 'string|nullable',
            'proprietaire' => 'string|nullable',
            'responsable' => 'string|nullable',
            'stat_nb' => 'integer|min:0',
            'wgs84' => 'string|nullable',
            'statut' => 'boolean',
            'localite_id' => 'integer|min:1',
            'exercice_comptable_id' => 'integer|min:1',
            'intervention_traitement_id' => 'integer|min:1',
            'stat_federal_id' => 'integer|min:1',
            'sapeur_id' => 'integer|min:1',
            'type_intervention_id' => 'integer|min:1',
        ]);

        $intervention = InterventionBusiness::createIntervention($data);
        return response()->json(['data' => $intervention], 201);
    }

    public function complet(Request $request)
    {
        $intervention = $request->validate([
            'date_debut' => 'date|required',
            'heure_debut' => 'date_format:H:i|required',
            'date_fin' => 'date|after_or_equal:date_debut|required',
            'heure_fin' => 'date_format:H:i|required',
            'lieu' => 'string|nullable',
            'objet' => 'string|required',
            'rapport_police' => 'boolean',
            'agent' => 'string|nullable',
            'degre' => 'integer|min:1|max:4|required',
            'sauve_personne' => 'integer|min:0',
            'sauve_animaux' => 'integer|min:0',
            'description' => 'string|nullable',
            'proprietaire' => 'string|nullable',
            'responsable' => 'string|nullable',
            'stat_nb' => 'integer|min:0',
            'wgs84' => 'string|nullable',
            'statut' => 'boolean',
            'localite_id' => 'integer|min:1|required',
            'stat_federal_id' => 'integer|min:1|required',
            'sapeur_id' => 'integer|min:1|required',
            'type_intervention_id' => 'integer|min:1|required',
        ]);

        $quittances = $request->validate(['quittances.*' => 'integer']);
        $quittances = $quittances['quittances'] ?? [];

        // Correctif temporaire : d'anciennes versions de l'app mobile pouvaient
        // envoyer un "debut" vide pour un sapeur ajouté en lot (bug corrigé côté
        // app). On déduit une valeur par défaut à partir du début de
        // l'intervention pour laisser passer l'export au lieu de le rejeter.
        $sapeursInput = $request->input('sapeurs', []);
        $defautDebut = $this->defautSapeurDebut($intervention);
        foreach ($sapeursInput as $index => $sapeur) {
            if (($sapeur['debut'] ?? null) === null) {
                $sapeursInput[$index]['debut'] = $defautDebut;
            }
        }
        $request->merge(['sapeurs' => $sapeursInput]);

        $sapeurs = $request->validate([
            'sapeurs.*.sapeur_id' => 'integer|required',
            'sapeurs.*.debut' => 'date_format:Y-m-d H:i|required',
            'sapeurs.*.fin' => 'date_format:Y-m-d H:i|required|after:sapeurs.*.debut',
            'sapeurs.*.piquet' => 'boolean|required',
        ]);
        $sapeurs = $sapeurs['sapeurs'] ?? [];
        $missions = $request->validate([
            'missions.*.titre' => 'string|required',
            'missions.*.resume' => 'string|nullable',
            'missions.*.debut' => 'date_format:Y-m-d H:i|required',
            'missions.*.fin' => 'date_format:Y-m-d H:i|required|after_or_equal:missions.*.debut',
            'missions.*.sapeur_id' => 'integer|exists:sapeurs,id|required_without:missions.*.sapeur',
            'missions.*.sapeur' => 'string|required_without:missions.*.sapeur_id',
        ]);
        $missions = $missions['missions'] ?? [];
        $appels = $request->validate([
            'appels.*.date' => 'string|required',
            'appels.*.numero' => 'string|required',
            'appels.*.nom' => 'string|required',
            'appels.*.commentaire' => 'string|nullable',
        ]);
        $appels = $appels['appels'] ?? [];
        $jalons = $request->validate([
            'jalons.*.titre' => 'string|required',
            'jalons.*.date_time' => 'string|required',
            'jalons.*.description' => 'string|nullable',
            'jalons.*.sapeur_id' => 'integer|nullable|exists:sapeurs,id',
            'jalons.*.sapeur' => 'string|nullable',
        ]);
        $jalons = $jalons['jalons'] ?? [];
        $vehicules = $request->validate(['vehicules.*' => 'integer']);
        $vehicules = $vehicules['vehicules'] ?? [];
        $groupes = $request->validate([
            'groupes.*.no' => 'nullable|max:10',
            'groupes.*.designation' => 'string|required',
        ]);
        $groupes = $groupes['groupes'] ?? [];
        $materiel = $request->validate([
            // Soit un ancien matériel, soit un type de matériel
            'materiel.*.materiel_id' => 'nullable|required_without:materiel.*.materiel_type_id|prohibits:materiel.*.materiel_type_id|integer|exists:materiels,id',
            'materiel.*.materiel_type_id' => 'nullable|integer|exists:materiel_types,id',
            'materiel.*.quantite' => 'numeric|required',
            'materiel.*.heures_utilisation' => 'nullable|numeric|min:0|max:9999.99',
        ]);
        $materiel = $materiel['materiel'] ?? [];

        try {
            $intervention = InterventionBusiness::importIntervention($intervention, $sapeurs, $groupes, $missions, $appels, $jalons, $vehicules, $materiel, $quittances);
        } catch (Exception $e) {
            Log::error("Intervention Export", [
                "intervention" => $intervention,
                "sapeurs" => $sapeurs,
                "missions" => $missions,
                "appels" => $appels,
                "jalons" => $jalons,
                "vehicules" => $vehicules,
                "groupes" => $groupes,
                "materiel" => $materiel,
                "exception" => $e,
            ]);
            return response()->json(['message' => 'Une erreur est survenue lors de l\'export de votre intervention, contacter l\'administrateur'], 500);
        }

        return response()->json(['data' => $intervention]);
    }

    /**
     * @param array<string, mixed> $intervention Données déjà validées de l'intervention
     */
    private function defautSapeurDebut(array $intervention): string
    {
        $debut = Carbon::parse($intervention['date_debut'])->setTimeFromTimeString($intervention['heure_debut']);
        $debut->minute($debut->minute - ($debut->minute % 15))->second(0);

        return $debut->format('Y-m-d H:i');
    }

    public function show($id)
    {
        $intervention = Intervention::find($id);
        return response()->json(['data' => $intervention]);
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'date_debut' => 'date',
            'heure_debut' => 'date_format:H:i',
            'date_fin' => 'date|after_or_equal:date_debut',
            'heure_fin' => 'date_format:H:i',
            'lieu' => 'string|nullable',
            'objet' => 'string',
            'rapport_police' => 'boolean',
            'agent' => 'string|nullable',
            'degre' => 'integer|min:1|max:4',
            'sauve_personne' => 'integer|min:0|max:50',
            'sauve_animaux' => 'integer|min:0|max:50',
            'description' => 'string|nullable',
            'proprietaire' => 'string|nullable',
            'responsable' => 'string|nullable',
            'stat_nb' => 'integer|min:0',
            'wgs84' => 'string|nullable',
            'localite_id' => 'integer|min:1',
            'exercice_comptable_id' => 'integer|min:1',
            'intervention_traitement_id' => 'integer|min:1',
            'stat_federal_id' => 'integer|min:1',
            'sapeur_id' => 'integer|min:1',
            'type_intervention_id' => 'integer|min:1',
        ]);

        $intervention = InterventionBusiness::editInterventionInformationsById($id, $data);
        return response()->json(['data' => $intervention]);
    }

    public function valider($id)
    {
        $statut = InterventionBusiness::validerInterventionById($id);
        return response()->json(['data' => $statut]);
    }

    public function devalider(int $id)
    {
        $statut = InterventionBusiness::devaliderInterventionById($id);
        return response()->json(['data' => $statut]);
    }

    public function rapport(Request $request, $id)
    {
        $request->merge([
            'infoGeneral' => $request->input('infoGeneral') == 'true',
            'description' => $request->input('description') == 'true',
            'groupes' => $request->input('groupes') == 'true',
            'presences' => $request->input('presences') == 'true',
            'presencesResume' => $request->input('presencesResume') == 'true',
            'montants' => $request->input('montants') == 'true'
                && in_array('comptabilite.lecture', $request->attributes->get('permissions', [])),
            'vehicules' => $request->input('vehicules') == 'true',
            'materiel' => $request->input('materiel') == 'true',
            'absents' => $request->input('absents') == 'true',
            'statut' => $request->input('statut') == 'true',
            'missions' => $request->input('missions') == 'true',
            'appels' => $request->input('appels') == 'true',
            'jalons' => $request->input('jalons') == 'true',
        ]);

        $params = $request->validate([
            'infoGeneral' => 'boolean',
            'description' => 'boolean',
            'groupes' => 'boolean',
            'presences' => 'boolean',
            'presencesResume' => 'boolean',
            'montants' => 'boolean',
            'vehicules' => 'boolean',
            'materiel' => 'boolean',
            'absents' => 'boolean',
            'statut' => 'boolean',
            'missions' => 'boolean',
            'appels' => 'boolean',
            'jalons' => 'boolean',
        ]);

        $sisKey = $request->header('Sis-Key', Null);
        return InterventionBusiness::rapport($id, $params, $sisKey);
    }

    public function destroy($id)
    {
        $statut = InterventionBusiness::deleteInterventionById($id);
        return response()->json(null, 204);
    }
}
