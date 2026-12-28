<?php

namespace App\Console\Commands;

use App\Domaine\Business\SapeurBusiness;
use App\Models\Fonction;
use App\Models\Grade;
use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventaire des grades et des fonctions de chaque SIS, pour préparer la migration vers le groupe
 * de grades « Instructeur ». Une ligne par libellé, avec les SIS qui l'utilisent et le nombre de
 * sapeurs actifs qui ont ce grade ou cette fonction aujourd'hui. Lecture seule.
 */
class DbsGradesFonctions extends Command
{
    protected $signature = 'dbs:grades-fonctions {--sis=* : Limiter à ces SIS}';

    protected $description = 'Liste les grades et fonctions de tous les SIS, avec le détail des instructeurs';

    private const array GROUPES = [
        Grade::GROUPE_OFFICIER => 'Officier',
        Grade::GROUPE_SOUS_OFFICIER => 'Sous-officier',
        Grade::GROUPE_SAPEUR => 'Sapeur',
        Grade::GROUPE_INSTRUCTEUR => 'Instructeur',
    ];

    public function handle(): int
    {
        $sisKeys = $this->option('sis') ?: Sis::keys();
        foreach ($sisKeys as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }

        $grades = collect(Sis::each(fn(string $sis) => $this->grades($sis), $sisKeys))->flatten(1);
        $fonctions = collect(Sis::each(fn(string $sis) => $this->fonctions($sis), $sisKeys))->flatten(1);
        $instructeurs = collect(Sis::each(fn(string $sis) => $this->instructeurs($sis), $sisKeys))->flatten(1);

        $this->info('Grades');
        $this->table(
            ['Grade', 'Abréviation', 'Groupe', 'Sapeurs actifs', 'Nb SIS', 'SIS'],
            $this->regrouper($grades, count($sisKeys))
        );

        $this->info('Fonctions');
        $this->table(
            ['Fonction', 'Abréviation', 'Active', 'Sapeurs actifs', 'Nb SIS', 'SIS'],
            $this->regrouper($fonctions, count($sisKeys))
        );

        $this->info('Sapeurs actifs dont le grade ou une fonction en cours contient « instr »');
        if ($instructeurs->isEmpty()) {
            $this->line('Aucun');
        } else {
            $this->table(['SIS', 'Grade actuel', 'Fonction', 'Sapeurs actifs'], $instructeurs->all());
        }

        return self::SUCCESS;
    }

    private function grades(string $sis): Collection
    {
        $nombres = DB::table('sapeurs')
            ->joinSub($this->gradesActuels(), 'actuels', 'actuels.sapeur_id', '=', 'sapeurs.id')
            ->where('sapeurs.statut_sapeur', SapeurBusiness::STATUT_ACTIF)
            ->groupBy('actuels.grade_id')
            ->selectRaw('actuels.grade_id, COUNT(*) AS nombre')
            ->pluck('nombre', 'grade_id');

        return Grade::orderByDesc('tri')->get()->map(fn(Grade $grade) => [
            'sis' => $sis,
            'cle' => [$grade->designation, $grade->abreviation, self::GROUPES[$grade->groupe] ?? "Inconnu ({$grade->groupe})"],
            'tri' => $grade->tri,
            'nombre' => $nombres[$grade->id] ?? 0,
        ]);
    }

    private function fonctions(string $sis): Collection
    {
        $nombres = $this->fonctionsEnCours()
            ->groupBy('fonction_sapeur.fonction_id')
            ->selectRaw('fonction_sapeur.fonction_id, COUNT(DISTINCT sapeurs.id) AS nombre')
            ->pluck('nombre', 'fonction_id');

        return Fonction::orderByDesc('tri')->get()->map(fn(Fonction $fonction) => [
            'sis' => $sis,
            'cle' => [$fonction->nom, $fonction->abreviation, $fonction->actif ? 'oui' : 'non'],
            'tri' => $fonction->tri,
            'nombre' => $nombres[$fonction->id] ?? 0,
        ]);
    }

    private function instructeurs(string $sis): Collection
    {
        $parFonction = $this->fonctionsEnCours()
            ->join('fonctions', 'fonctions.id', '=', 'fonction_sapeur.fonction_id')
            ->leftJoinSub($this->gradesActuels(), 'actuels', 'actuels.sapeur_id', '=', 'sapeurs.id')
            ->leftJoin('grades', 'grades.id', '=', 'actuels.grade_id')
            ->whereAny(['fonctions.nom', 'fonctions.abreviation', 'grades.designation', 'grades.abreviation'], 'like', '%instr%')
            ->groupBy('grades.designation', 'fonctions.nom')
            ->orderBy('fonctions.nom')
            ->orderBy('grades.designation')
            ->selectRaw('grades.designation AS grade, fonctions.nom AS fonction, COUNT(DISTINCT sapeurs.id) AS nombre')
            ->get();

        // Grade d'instructeur sans aucune fonction en cours
        $sansFonction = DB::table('sapeurs')
            ->joinSub($this->gradesActuels(), 'actuels', 'actuels.sapeur_id', '=', 'sapeurs.id')
            ->join('grades', 'grades.id', '=', 'actuels.grade_id')
            ->where('sapeurs.statut_sapeur', SapeurBusiness::STATUT_ACTIF)
            ->whereAny(['grades.designation', 'grades.abreviation'], 'like', '%instr%')
            ->whereNotIn('sapeurs.id', $this->fonctionsEnCours()->select('sapeurs.id'))
            ->groupBy('grades.designation')
            ->selectRaw('grades.designation AS grade, NULL AS fonction, COUNT(*) AS nombre')
            ->get();

        return $parFonction->concat($sansFonction)
            ->map(fn($ligne) => [$sis, $ligne->grade ?? '-', $ligne->fonction ?? '-', $ligne->nombre]);
    }

    /**
     * Grade le plus élevé obtenu à ce jour, comme sur le formulaire de l'ECA.
     */
    private function gradesActuels()
    {
        $classement = DB::table('grade_sapeur')
            ->join('grades', 'grades.id', '=', 'grade_sapeur.grade_id')
            ->where('grade_sapeur.date', '<=', now()->toDateString())
            ->selectRaw('grade_sapeur.sapeur_id, grade_sapeur.grade_id, ROW_NUMBER() OVER (PARTITION BY grade_sapeur.sapeur_id ORDER BY grades.tri DESC, grade_sapeur.date DESC) AS rang');

        return DB::query()->fromSub($classement, 'classement')->where('rang', 1)->select('sapeur_id', 'grade_id');
    }

    private function fonctionsEnCours()
    {
        $aujourdhui = now()->toDateString();

        return DB::table('fonction_sapeur')
            ->join('sapeurs', 'sapeurs.id', '=', 'fonction_sapeur.sapeur_id')
            ->where('sapeurs.statut_sapeur', SapeurBusiness::STATUT_ACTIF)
            ->where('fonction_sapeur.debut', '<=', $aujourdhui)
            ->where(fn($query) => $query->whereNull('fonction_sapeur.fin')->orWhere('fonction_sapeur.fin', '>=', $aujourdhui));
    }

    /**
     * Une ligne par libellé, abréviation et groupe/statut identiques.
     */
    private function regrouper(Collection $elements, int $totalSis): array
    {
        return $elements
            ->groupBy(fn(array $element) => json_encode($element['cle']))
            ->sortByDesc(fn(Collection $groupe) => $groupe->max('tri'))
            ->map(function (Collection $groupe) use ($totalSis) {
                $sis = $groupe->pluck('sis')->unique();

                return [
                    ...$groupe->first()['cle'],
                    $groupe->sum('nombre'),
                    $sis->count(),
                    $totalSis > 1 && $sis->count() === $totalSis ? 'tous' : $sis->implode(', '),
                ];
            })
            ->values()
            ->all();
    }
}
