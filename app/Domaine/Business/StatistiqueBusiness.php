<?php

namespace App\Domaine\Business;

use App\Application\Typst\TypstTemplate;
use App\Application\Typst\TypstToPdfGenerator;
use App\Models\ExerciceComptable;
use App\Models\Grade;
use App\Models\GradeSapeur;
use App\Models\Intervention;
use App\Models\Mutation;
use App\Models\Sapeur;
use App\Models\SisParam;
use App\Models\StatFederal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StatistiqueBusiness
{
    /**
     * Chiffres du formulaire 103 « Statistiques sapeurs-pompiers » de l'ECA Jura.
     *
     * L'effectif est celui du 31 décembre de l'année de l'exercice : sapeurs incorporés ce jour-là (sans les civils
     * ni les jeunes sapeurs-pompiers), avec leur grade le plus élevé obtenu jusque-là.
     *
     * @return array<string, mixed>
     */
    public static function donneesFormulaireEca(int $exerciceComptableId): array
    {
        $exercice = ExerciceComptable::findOrFail($exerciceComptableId);
        $finAnnee = "{$exercice->annee}-12-31";

        $sapeurIds = Mutation::where('nature', SapeurBusiness::NATURE_SAPEUR)
            ->where('incorporation', '<=', $finAnnee)
            ->where(fn($query) => $query->whereNull('sortie')->orWhere('sortie', '>=', $finAnnee))
            ->distinct()
            ->pluck('sapeur_id');

        $grades = GradeSapeur::whereIn('sapeur_id', $sapeurIds)
            ->where('date', '<=', $finAnnee)
            ->join('grades', 'grades.id', '=', 'grade_sapeur.grade_id')
            ->orderByDesc('grades.tri')
            ->get(['grade_sapeur.sapeur_id', 'grades.groupe', 'grades.designation', 'grades.abreviation'])
            ->unique('sapeur_id');

        // Les jeunes sapeurs-pompiers ne font pas partie de l'effectif
        [$gradesJsp, $grades] = $grades->partition(
            fn($grade) => Str::startsWith(Str::lower($grade->abreviation), 'jsp') || Str::is('jeune*sapeur*', $grade->designation, true)
        );
        $sapeurIds = $sapeurIds->diff($gradesJsp->pluck('sapeur_id'));

        $groupes = $grades->countBy('groupe');
        $civilites = Sapeur::whereIn('id', $sapeurIds)->pluck('civilite_id')->countBy();

        $heuresParIntervention = DB::table('intervention_sapeur')
            ->selectRaw('intervention_id, SUM(TIMESTAMPDIFF(MINUTE, debut, fin)) / 60 AS heures')
            ->groupBy('intervention_id');

        $interventions = Intervention::where('exercice_comptable_id', $exerciceComptableId)
            ->leftJoinSub($heuresParIntervention, 'presences', 'presences.intervention_id', '=', 'interventions.id')
            ->groupBy('stat_federal_id')
            ->selectRaw('stat_federal_id, SUM(stat_nb) AS nb, COALESCE(SUM(presences.heures), 0) AS heures, SUM(sauve_personne) AS personnes, SUM(sauve_animaux) AS animaux')
            ->toBase()
            ->get()
            ->keyBy('stat_federal_id');

        $sis = SisParam::first();

        return [
            'annee' => $exercice->annee,
            'sis' => $sis?->nom,
            'arrondissement' => $sis?->no_arrondissement,
            'effectif' => [
                'total' => $sapeurIds->count(),
                'hommes' => $civilites[1] ?? 0,
                'femmes' => $civilites[2] ?? 0,
                'queer' => $civilites[3] ?? 0,
                'officiers' => $groupes[Grade::GROUPE_OFFICIER] ?? 0,
                'sous_officiers' => $groupes[Grade::GROUPE_SOUS_OFFICIER] ?? 0,
                'instructeurs' => $groupes[Grade::GROUPE_INSTRUCTEUR] ?? 0,
            ],
            // Une ligne par statistique fédérale, même sans intervention
            'interventions' => StatFederal::orderBy('tri')->get()->map(fn(StatFederal $statistique) => [
                'description' => $statistique->description,
                'nb' => (int) ($interventions[$statistique->id]->nb ?? 0),
                'heures' => round((float) ($interventions[$statistique->id]->heures ?? 0), 2),
            ])->all(),
            'sauvetages' => [
                'personnes' => (int) $interventions->sum('personnes'),
                'animaux' => (int) $interventions->sum('animaux'),
            ],
        ];
    }

    public static function formulaireEca(int $exerciceComptableId, string $sisKey)
    {
        $content = TypstToPdfGenerator::generateDocument(
            TypstTemplate::FormulaireEca,
            self::donneesFormulaireEca($exerciceComptableId),
            SisParamBusiness::getLogo($sisKey)
        );
        return response()->streamDownload(
            function () use ($content) {
                echo $content;
            },
            'formulaire-eca.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }
}
