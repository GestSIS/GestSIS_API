<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\ImputationBusiness;
use Illuminate\Support\Facades\DB;

class InterventionStatistiqueController extends Controller
{
    /**
     * Quantités par type de matériel et, pour les lignes pas encore migrées, par ancien matériel.
     */
    public function materiel(int $exerciceComptableId)
    {
        $data = DB::select("SELECT im.materiel_type_id, im.materiel_id,
                    COALESCE(mt.designation, m.designation) AS designation,
                    u.abreviation AS unite_abreviation,
                    SUM(im.quantite) AS nb,
                    SUM(im.heures_utilisation) AS heures
                FROM intervention_materiel AS im
                INNER JOIN interventions AS i ON i.id = im.intervention_id
                LEFT JOIN materiel_types AS mt ON mt.id = im.materiel_type_id
                LEFT JOIN materiels AS m ON m.id = im.materiel_id
                LEFT JOIN type_unites AS u ON u.id = COALESCE(m.type_unite_id, ?)
                WHERE i.exercice_comptable_id = ?
                GROUP BY im.materiel_type_id, im.materiel_id, COALESCE(mt.designation, m.designation), u.abreviation
            ", [ImputationBusiness::UNITE_PIECE, $exerciceComptableId]);

        return response()->json(['data' => $data]);
    }

    public function vehicule($exerciceComptableId)
    {
        $data = DB::select("SELECT iv.vehicule_id, sum(i.stat_nb) as nb
                FROM intervention_vehicule as iv
                INNER JOIN interventions as i ON i.id = iv.intervention_id
                WHERE i.exercice_comptable_id = ?
                GROUP BY iv.vehicule_id
            ", [$exerciceComptableId]);

        return response()->json(['data' => $data]);
    }

    public function typeIntervention($exerciceComptableId)
    {
        $materiels = DB::select("SELECT t.id, SUM(i.stat_nb) AS nb, SUM(isa.heures) AS heures
                FROM type_interventions AS t
                INNER JOIN interventions AS i ON i.type_intervention_id = t.id
                LEFT OUTER JOIN (
                    SELECT intervention_id, SUM(TIMESTAMPDIFF(MINUTE, debut, fin)) / 60 AS heures
                    FROM intervention_sapeur
                    GROUP BY intervention_id
                ) AS isa ON i.id = isa.intervention_id
                WHERE i.exercice_comptable_id = ?
                GROUP BY t.id;
            ", [$exerciceComptableId]);

        return response()->json(['data' => $materiels]);
    }

    public function statFederal($exerciceComptableId)
    {
        $materiels = DB::select("SELECT s.id, SUM(i.stat_nb) AS nb, SUM(isa.heures) AS heures
                FROM stat_federals AS s
                INNER JOIN interventions AS i ON i.stat_federal_id = s.id
                LEFT OUTER JOIN (
                    SELECT intervention_id, SUM(TIMESTAMPDIFF(MINUTE, debut, fin)) / 60 AS heures
                    FROM intervention_sapeur
                    GROUP BY intervention_id
                ) AS isa ON i.id = isa.intervention_id
                WHERE i.exercice_comptable_id = ?
                GROUP BY s.id;
            ", [$exerciceComptableId]);

        return response()->json(['data' => $materiels]);
    }

    public function traitement($exerciceComptableId)
    {
        $materiels = DB::select("SELECT i.intervention_traitement_id AS id, SUM(i.stat_nb) as nb
                FROM interventions as i
                WHERE i.exercice_comptable_id = ?
                GROUP BY i.intervention_traitement_id;
            ", [$exerciceComptableId]);

        return response()->json(['data' => $materiels]);
    }

    public function heuresParTrancheHoraire($exerciceComptableId)
    {
        // TODO: not yet implemented
        return response()->json(['data' => null]);
    }

    public function heuresParJour($exerciceComptableId)
    {
        $materiels = DB::select("SELECT i.intervention_traitement_id AS id, SUM(i.stat_nb) as nb
                FROM interventions as i
                WHERE i.exercice_comptable_id = ?
                GROUP BY i.intervention_traitement_id;
            ", [$exerciceComptableId]);

        return response()->json(['data' => $materiels]);
    }

    public function heureParMois($exerciceComptableId)
    {
        $materiels = DB::select("SELECT i.intervention_traitement_id AS id, SUM(i.stat_nb) as nb
                FROM interventions as i
                WHERE i.exercice_comptable_id = ?
                GROUP BY i.intervention_traitement_id;
            ", [$exerciceComptableId]);

        return response()->json(['data' => $materiels]);
    }
}
