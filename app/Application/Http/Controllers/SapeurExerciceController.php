<?php

namespace App\Application\Http\Controllers;

use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use App\Models\Travail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SapeurExerciceController extends Controller
{

    public function index(Request $request, $sapeurId, $exerciceComptableId)
    {
        $perms = $request->attributes->get('permissions', []);
        $canReadExcuses = in_array('exercice.presence', $perms) || in_array('exercice.validation', $perms);

        // Fiches de travail du sapeur liées à un exercice (remplacent les heures supplémentaires)
        $travaux = Travail::where('sapeur_id', '=', $sapeurId)->whereNotNull('exercice_id')->get()->toArray();
        $sapeurs = ExerciceSapeur::where('sapeur_id', '=', $sapeurId)->get()
            ->makeHidden($canReadExcuses ? [] : ExerciceSapeur::PRIVATE_FIELDS)
            ->toArray();

        $exercices = Exercice::where('exercice_comptable_id', '=', $exerciceComptableId)
            ->whereIn('id', array_merge(
                array_map(fn($t) => $t['exercice_id'], $travaux),
                array_map(fn($h) => $h['exercice_id'], $sapeurs),
            ))->get()->toArray();

        $dictionary = [];
        foreach ($exercices as $exercice) {
            $dictionary[$exercice['id']] = $exercice;
            $dictionary[$exercice['id']]['travaux'] = [];
            // Compatibilité : l'appli mobile (versions antérieures aux fiches de travail) lit encore `heures`
            $dictionary[$exercice['id']]['heures'] = [];
            $dictionary[$exercice['id']]['presence'] = null;
        }

        foreach ($sapeurs as $sapeur) {
            if (array_key_exists($sapeur['exercice_id'], $dictionary)) {
                $dictionary[$sapeur['exercice_id']]['presence'] = $sapeur;
            }
        }
        foreach ($travaux as $travail) {
            if (array_key_exists($travail['exercice_id'], $dictionary)) {
                $dictionary[$travail['exercice_id']]['travaux'][] = $travail;
            }
        }

        $cours = array_values($dictionary);
        return response()->json(['data' => $cours]);
    }

    public function stat(int $exercice_comptable_id)
    {
        $data = DB::select("SELECT es.id, es.exercice_id, es.sapeur_id, es.convoque, es.present, es.absent, es.remplace,
                    es.excuse_type_id, es.excuse_statut
                FROM exercice_sapeur as es
                INNER JOIN exercices as e ON e.id = es.exercice_id
                WHERE e.exercice_comptable_id = ?
            ", [$exercice_comptable_id]);

        return response()->json(['data' => $data]);
    }
}
