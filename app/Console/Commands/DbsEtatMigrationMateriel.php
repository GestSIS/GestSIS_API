<?php

namespace App\Console\Commands;

use App\Models\InterventionMateriel;
use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * État de la migration du matériel d'intervention vers les types de matériel : lignes
 * encore rattachées à un ancien matériel, par SIS et par matériel. Une ligne récente
 * vient d'une ancienne version du mobile encore en service. Lecture seule, temporaire :
 * disparaît avec la table `materiels`.
 */
class DbsEtatMigrationMateriel extends Command
{
    protected $signature = 'dbs:etat-migration-materiel {--sis=* : Limiter à ces SIS}';

    protected $description = 'Liste par SIS les lignes de matériel d\'intervention restant à migrer';

    public function handle(): int
    {
        $requestedSis = $this->option('sis');
        foreach ($requestedSis as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }

        $remainingBySis = Sis::each(function (string $sis): int {
            $rows = $this->remainingRows();
            $count = array_sum(array_column($rows, 1));

            if ($count === 0) {
                $this->info("SIS {$sis} : migration terminée");
            } else {
                $this->warn("SIS {$sis} : {$count} lignes à migrer");
                $this->table(['Matériel', 'Lignes', 'Plus récente'], $rows);
            }

            return $count;
        }, $requestedSis === [] ? null : $requestedSis);

        return array_sum($remainingBySis) === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Les anciennes lignes importées du mobile n'ont pas de date de création : celle de
     * l'intervention, créée dans la même requête, la remplace.
     *
     * @return array<int, array{0: string, 1: int, 2: string}>
     */
    private function remainingRows(): array
    {
        return InterventionMateriel::nonMigrees()
            ->join('materiels', 'materiels.id', '=', 'intervention_materiel.materiel_id')
            ->join('interventions', 'interventions.id', '=', 'intervention_materiel.intervention_id')
            ->groupBy('materiels.id', 'materiels.designation')
            ->orderBy('materiels.designation')
            ->toBase()
            ->get([
                'materiels.designation',
                DB::raw('COUNT(*) as total'),
                DB::raw('MAX(COALESCE(intervention_materiel.created_at, interventions.created_at)) as latest'),
            ])
            ->map(fn (object $row): array => [
                $row->designation,
                (int) $row->total,
                $row->latest === null ? '-' : Carbon::parse($row->latest)->format('d.m.Y'),
            ])
            ->all();
    }
}
