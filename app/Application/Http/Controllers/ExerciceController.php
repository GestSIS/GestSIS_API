<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\ExerciceBusiness;
use App\Models\Exercice;
use App\Models\ExerciceSapeur;
use App\Models\Travail;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ExerciceController extends Controller
{

    public function index(Request $request)
    {
        $exerciceComptableId = $request->input('exercice_comptable_id');
        if (!$exerciceComptableId) {
            return response()->json(["Missing `exercice_comptable_id` parameter", 400]);
        }

        $columns = ['id', 'exercice_categorie_id', 'designation', 'date', 'heure', 'duree', 'lieu', 'communications', 'statut', 'localite_id', 'exercice_comptable_id'];
        $exercices = Exercice::where('exercice_comptable_id', $exerciceComptableId)
            ->withCount('sms')
            ->get($columns);

        return response()->json(['data' => $exercices]);
    }

    public function absences(Request $request, $exerciceComptableId)
    {
        $perms = $request->attributes->get('permissions', []);
        $canReadExcuses = in_array('exercice.presence', $perms) || in_array('exercice.validation', $perms);

        $absences = ExerciceSapeur::join('exercices', 'exercices.id', '=', 'exercice_sapeur.exercice_id')
            ->join('exercice_categories', 'exercices.exercice_categorie_id', '=', 'exercice_categories.id')
            ->where('exercices.exercice_comptable_id', '=', $exerciceComptableId)
            ->where('exercices.date', '<=', Carbon::now())
            ->where('exercice_categories.amendable', '=', True)
            ->where('exercices.statut', '<>', ExerciceBusiness::EXERCICE_STATUT_ANNULE)
            // Une personne non convoquée n'a rien à faire revoir, même avec une excuse
            ->where('exercice_sapeur.convoque', '=', 1)
            ->where(function ($q) {
                $q->where('exercice_sapeur.present', '=', 0)
                    ->where('exercice_sapeur.remplace', '=', 0)
                    ->where('exercice_sapeur.absent', '=', 1)
                    ->orWhereNotNull('exercice_sapeur.excuse_type_id');
            })
            ->select('exercice_sapeur.*')
            ->get()
            ->makeHidden($canReadExcuses ? [] : ExerciceSapeur::PRIVATE_FIELDS)
            ->toArray();

        return response()->json(['data' => $absences]);
    }

    public function last()
    {
        $threshold = Carbon::now()->subMonth()->toDateTimeString();
        $exercices = Exercice::with(['sapeurs'])->where('date', '>=', $threshold)->get()->toArray();

        $exerciceIds = array_map(fn($e) => $e['id'], $exercices);
        // Fiches de travail liées, par sapeur (remplacent les heures supplémentaires)
        $travaux = Travail::whereIn('exercice_id', $exerciceIds)->get()->toArray();

        $indexedExercice = [];
        foreach ($exercices as $exercice) {
            $exercice['indexedSapeurs'] = [];
            foreach ($exercice['sapeurs'] as $sapeur) {
                $exercice['indexedSapeurs'][$sapeur['sapeur_id']] = $sapeur;
                $exercice['indexedSapeurs'][$sapeur['sapeur_id']]['travaux'] = [];
                // Compatibilité : l'appli mobile (versions antérieures aux fiches de travail) lit encore `heures`
                $exercice['indexedSapeurs'][$sapeur['sapeur_id']]['heures'] = [];
            }
            $indexedExercice[$exercice['id']] = $exercice;
        }

        foreach ($travaux as $travail) {
            if (!array_key_exists($travail['sapeur_id'], $indexedExercice[$travail['exercice_id']]['indexedSapeurs'])) {
                $indexedExercice[$travail['exercice_id']]['indexedSapeurs'][$travail['sapeur_id']] = [
                    'sapeur_id' => $travail['sapeur_id'],
                    'convoque' => False,
                    'present' => False,
                    'absent' => False,
                    'remplace' => False,
                    'excuse_type_id' => null,
                    'travaux' => [],
                    'heures' => [],
                ];
            }
            $indexedExercice[$travail['exercice_id']]['indexedSapeurs'][$travail['sapeur_id']]['travaux'][] = $travail;
        }

        return response()->json([
            'data' => array_map(function ($e) {
                $e['sapeurs'] = array_values($e['indexedSapeurs']);
                unset($e['indexedSapeurs']);
                return $e;
            }, array_values($indexedExercice))
        ]);
    }

    /**
     * Les heures supplémentaires sont remplacées par les fiches de travail : la liste reste
     * disponible, vide, pour l'appli mobile (versions antérieures aux fiches de travail).
     */
    public function heureExerciceTypes()
    {
        return response()->json(['data' => []]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => 'date|required',
            'heure' => 'date_format:H:i|required',
            'lieu' => 'string|nullable',
            'designation' => 'string|required',
            'communications' => 'string|nullable',
            'duree' => 'integer|min:1|max:780|required',
            'exercice_categorie_id' => 'integer|exists:exercice_categories,id|required',
            'localite_id' => 'integer|exists:localites,id|required',
            'exercice_comptable_id' => 'integer|exists:exercice_comptables,id|required'
        ]);

        $exercice = ExerciceBusiness::createExercice($data);
        return response()->json(['data' => $exercice], 201);
    }

    public function import(Request $request)
    {
        $data = $request->validate([
            'exercice_comptable_id' => 'integer|exists:exercice_comptables,id|required',
            'exercices' => 'array|min:1|max:500|required',
            'exercices.*.date' => 'date|required',
            'exercices.*.heure' => 'date_format:H:i|required',
            'exercices.*.lieu' => 'string|nullable',
            'exercices.*.designation' => 'string|required',
            'exercices.*.communications' => 'string|nullable',
            'exercices.*.duree' => 'integer|min:1|max:780|required',
            'exercices.*.exercice_categorie_id' => 'integer|exists:exercice_categories,id|required',
            'exercices.*.localite_id' => 'integer|exists:localites,id|required',
        ]);

        $exercices = ExerciceBusiness::importExercices($data['exercice_comptable_id'], $data['exercices']);
        return response()->json(['data' => $exercices], 201);
    }

    public function show(Request $request, int $id)
    {
        $perms = $request->attributes->get('permissions', []);
        $canReadExcuses = in_array('exercice.presence', $perms) || in_array('exercice.validation', $perms);

        $exercice = Exercice::with(['sapeurs'])->findOrFail($id);
        $exercice->sapeurs->makeHidden($canReadExcuses ? [] : ExerciceSapeur::PRIVATE_FIELDS);
        return response()->json(['data' => $exercice]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'date' => 'date',
            'heure' => 'date_format:H:i',
            'lieu' => 'string|nullable',
            'communications' => 'string|nullable',
            'designation' => 'string',
            'duree' => 'integer|min:1|max:780',
            'exercice_categorie_id' => 'integer|exists:exercice_categories,id',
            'localite_id' => 'integer|exists:localites,id'
        ]);

        $exercice = ExerciceBusiness::updatExercice($id, $data);
        return response()->json(['data' => $exercice]);
    }

    public function destroy($id)
    {
        ExerciceBusiness::deleteExerciceById($id);
        return response()->json(null, 204);
    }

    public function annuler($id)
    {
        $statut = ExerciceBusiness::cancelExerciceById($id);
        return response()->json(['data' => ['statut' => $statut]]);
    }

    public function reactiver($id)
    {
        $statut = ExerciceBusiness::reactivateExerciceById($id);
        return response()->json(['data' => ['statut' => $statut]]);
    }

    public function dupliquer(Request $request, int $id)
    {
        $data = $request->validate([
            'date' => 'date|required',
            'designation' => 'string|required',
            'garder_sapeurs' => 'boolean|required',
        ]);

        $exercice = ExerciceBusiness::dupliquerExercice($id, $data);
        return response()->json(['data' => $exercice], 201);
    }

    public function valider($id)
    {
        $exercice = ExerciceBusiness::validateExerciceById($id);
        return response()->json(['data' => $exercice]);
    }

    public function devalider($id)
    {
        $statut = ExerciceBusiness::devaliderExerciceById($id);
        return response()->json(['data' => ['statut' => $statut]]);
    }

    public function listeAppel(Request $request, $exerciceId)
    {
        $sisKey = $request->header('Sis-Key', Null);
        return ExerciceBusiness::listeAppel($exerciceId, $sisKey);
    }

    public function listePresence(Request $request, $exerciceId)
    {
        $sisKey = $request->header('Sis-Key', Null);
        return ExerciceBusiness::listePresence($exerciceId, $sisKey);
    }
}
