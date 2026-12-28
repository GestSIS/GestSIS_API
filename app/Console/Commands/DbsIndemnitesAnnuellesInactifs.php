<?php

namespace App\Console\Commands;

use App\Domaine\Business\ImputationBusiness;
use App\Models\Ecriture;
use App\Models\ExerciceComptable;
use App\Models\Mutation;
use App\Support\Sis;
use Illuminate\Console\Command;

/**
 * Pour chaque SIS et chaque exercice comptable : les personnes ayant reçu des indemnités
 * ou frais annuels alors qu'aucune de leurs mutations (sapeur ou civile) n'était active
 * durant cet exercice. Lecture seule.
 */
class DbsIndemnitesAnnuellesInactifs extends Command
{
    protected $signature = 'dbs:indemnites-annuelles-inactifs
                            {--sis=* : Limiter à ces SIS}';

    protected $description = 'Liste par SIS et exercice comptable les indemnités annuelles des personnes inactives durant tout l\'exercice';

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

            $this->info("SIS {$sis} : {$personnes} personne(s) concernée(s), {$total} CHF");
            $this->table(
                ['Exercice', 'ID', 'Personne', 'Sortie avant exercice', 'Montant', 'Dont dans un décompte'],
                array_map(fn (array $row): array => [
                    $row['exercice'],
                    $row['sapeur_id'],
                    $row['personne'],
                    $row['sortie'],
                    $this->montant($row['total']),
                    $this->montant($row['decompte']),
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
        $rows = [];

        foreach (ExerciceComptable::orderBy('debut')->get() as $exercice) {
            $activeSapeurIds = Mutation::where('incorporation', '<=', $exercice->fin)
                ->where(fn ($query) => $query->whereNull('sortie')->orWhere('sortie', '>=', $exercice->debut))
                ->select('sapeur_id');

            $ecrituresParSapeur = Ecriture::with('sapeur.mutations')
                ->where('exercice_comptable_id', $exercice->id)
                ->where('module', ImputationBusiness::ECRITURE_MODULE_FRAIS_INDEMNITE_ANNUEL)
                ->whereNotNull('sapeur_id')
                ->whereNotIn('sapeur_id', $activeSapeurIds)
                ->get()
                ->groupBy('sapeur_id');

            foreach ($ecrituresParSapeur as $sapeurId => $ecritures) {
                $sapeur = $ecritures[0]->sapeur;
                $rows[] = [
                    'exercice' => $exercice->annee,
                    'sapeur_id' => $sapeurId,
                    'personne' => trim("{$sapeur->nom} {$sapeur->prenom} {$sapeur->suffixe}"),
                    // Dernière sortie avant l'exercice : la personne a pu être réincorporée depuis
                    'sortie' => $sapeur->mutations->where('sortie', '!=', null)->where('sortie', '<', $exercice->debut)->max('sortie') ?? '-',
                    'total' => $ecritures->sum('total'),
                    'decompte' => $ecritures->whereNotNull('decompte_id')->sum('total'),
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
