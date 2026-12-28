<?php

namespace App\Console\Commands;

use App\Domaine\Business\ImputationBusiness;
use App\Models\Ecriture;
use App\Models\ExerciceComptable;
use App\Models\Fonction;
use App\Models\FonctionSapeur;
use App\Models\Mutation;
use App\Support\Sis;
use Illuminate\Console\Command;

/**
 * Pour chaque SIS et chaque exercice comptable : les personnes ayant des indemnités
 * ou frais annuels pour des mois sans mutation active (ni sapeur, ni civile), avec le
 * montant généré et une estimation du trop-perçu. Lecture seule.
 *
 * L'estimation rapporte les mois dus aux mois de la fonction, retrouvée par son nom
 * dans la désignation de l'écriture.
 */
class DbsIndemnitesAnnuellesInactifs extends Command
{
    protected $signature = 'dbs:indemnites-annuelles-inactifs
                            {--sis=* : Limiter à ces SIS}';

    protected $description = 'Liste par SIS et exercice comptable les indemnités annuelles générées pour des périodes sans mutation active';

    public function handle(): int
    {
        $sisDemandes = $this->option('sis');
        foreach ($sisDemandes as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }

        Sis::each(function (string $sis): void {
            $rows = $this->rows();
            if ($rows === []) {
                $this->info("SIS {$sis} : aucune personne concernée");

                return;
            }

            $personnes = count(array_unique(array_column($rows, 'sapeur_id')));
            $total = $this->montant(array_sum(array_column($rows, 'total')));
            $tropPercu = $this->montant(array_sum(array_column($rows, 'trop_percu')));

            $this->info("SIS {$sis} : {$personnes} personne(s) concernée(s), {$total} CHF générés, dont environ {$tropPercu} CHF en trop");
            $this->table(
                ['Exercice', 'ID', 'Personne', 'Dernière sortie', 'Mois actifs', 'Montant', 'Dont dans un décompte', 'En trop (estimé)'],
                array_map(fn (array $row): array => [
                    $row['exercice'],
                    $row['sapeur_id'],
                    $row['personne'],
                    $row['sortie'],
                    $row['mois_actifs'],
                    $this->montant($row['total']),
                    $this->montant($row['decompte']),
                    $this->montant($row['trop_percu']),
                ], $rows)
            );
        }, $sisDemandes === [] ? null : $sisDemandes);

        return self::SUCCESS;
    }

    /**
     * Une ligne par exercice comptable et personne concernée, pour le SIS courant.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        $fonctions = Fonction::pluck('nom', 'id');
        $rows = [];

        foreach (ExerciceComptable::orderBy('debut')->get() as $exercice) {
            $ecrituresParSapeur = Ecriture::with('sapeur')
                ->where('exercice_comptable_id', $exercice->id)
                ->where('module', ImputationBusiness::ECRITURE_MODULE_FRAIS_INDEMNITE_ANNUEL)
                ->whereNotNull('sapeur_id')
                ->get()
                ->groupBy('sapeur_id');
            $mutationsParSapeur = Mutation::whereIn('sapeur_id', $ecrituresParSapeur->keys())->get()->groupBy('sapeur_id');
            $periodesParSapeur = FonctionSapeur::whereIn('sapeur_id', $ecrituresParSapeur->keys())->get()->groupBy('sapeur_id');

            // Équivaut à une personne incorporée pendant tout l'exercice
            $exerciceEntier = new Mutation(['incorporation' => $exercice->debut, 'sortie' => null]);

            foreach ($ecrituresParSapeur as $sapeurId => $ecritures) {
                $mutations = $mutationsParSapeur->get($sapeurId, collect())->toBase();
                $moisCouverts = fn ($periodes, $mutations): int => $periodes
                    ->crossJoin($mutations)
                    ->flatMap(fn (array $paire): array => ImputationBusiness::moisActifs($paire[0], $paire[1], $exercice->debut, $exercice->fin))
                    ->unique()
                    ->count();

                $tropPercu = 0.0;
                foreach ($ecritures as $ecriture) {
                    $periodes = $periodesParSapeur->get($sapeurId, collect())->toBase()
                        ->filter(fn ($periode): bool => str_ends_with($ecriture->designation, '(' . ($fonctions[$periode->fonction_id] ?? '') . ')'))
                        ->map(fn ($periode): array => ['debut' => $periode->debut, 'fin' => $periode->fin])
                        ->values();

                    // Fonction renommée, supprimée ou terminée avant l'exercice depuis la génération : on se base sur tout l'exercice
                    if ($moisCouverts($periodes, [$exerciceEntier]) === 0) {
                        $periodes = collect([['debut' => $exercice->debut, 'fin' => null]]);
                    }

                    $moisFonction = $moisCouverts($periodes, [$exerciceEntier]);
                    $moisDus = $moisCouverts($periodes, $mutations);
                    $tropPercu += $ecriture->total * (1 - $moisDus / $moisFonction);
                }

                if (round($tropPercu, 2) === 0.0) {
                    continue;
                }

                $exerciceComplet = collect([['debut' => $exercice->debut, 'fin' => null]]);
                $sapeur = $ecritures[0]->sapeur;
                $rows[] = [
                    'exercice' => $exercice->annee,
                    'sapeur_id' => $sapeurId,
                    'personne' => trim("{$sapeur->nom} {$sapeur->prenom} {$sapeur->suffixe}"),
                    'sortie' => $mutations->max('sortie') ?? '-',
                    'mois_actifs' => $moisCouverts($exerciceComplet, $mutations) . '/' . $moisCouverts($exerciceComplet, [$exerciceEntier]),
                    'total' => $ecritures->sum('total'),
                    'decompte' => $ecritures->whereNotNull('decompte_id')->sum('total'),
                    'trop_percu' => $tropPercu,
                ];
            }
        }

        return $rows;
    }

    private function montant(float|int|string $montant): string
    {
        return number_format((float) $montant, 2, '.', "'");
    }
}
