<?php

namespace App\Console\Commands;

use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recense, pour chaque SIS, les anciens matériels (`materiels`) utilisés en
 * intervention, avec leur unité, le nombre d'interventions qui les utilisent
 * et leurs quantités. Termine par un récapitulatif par unité et par la liste
 * des indices d'une unité litre (unité, désignation ou quantités non
 * entières), pour décider s'il faut ajouter cette unité aux types de
 * matériel. Lecture seule.
 */
class DbsMaterielsIntervention extends Command
{
    protected $signature = 'dbs:materiels-intervention {--sis=* : Limiter à ces SIS}';

    protected $description = 'Recense par SIS les matériels utilisés en intervention, avec leur unité et le nombre d\'interventions';

    private const NO_UNIT = 'non renseignée';

    /**
     * Litre écrit en toutes lettres, « lt », ou une quantité suivie de « l » (« 20 l », « 5l »).
     */
    private const LITRE_DESIGNATION = '/\blitres?\b|\blt\b|\d\s*l\b/iu';

    public function handle(): int
    {
        $requestedSis = $this->option('sis');
        foreach ($requestedSis as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }

        $resultsBySis = Sis::each(function (string $sis): array {
            $materiels = $this->usedMateriels();
            $units = $this->interventionCountByUnit();

            if ($materiels->isEmpty()) {
                $this->info("SIS {$sis} : aucun matériel utilisé en intervention");

                return ['materiels' => $materiels, 'units' => $units];
            }

            $this->line("SIS {$sis} :");
            $this->table(
                ['Matériel', 'Unité', 'Interventions', 'Quantité totale', 'Quantité max', 'Quantités non entières'],
                $materiels->map(fn (object $materiel): array => [
                    $materiel->designation,
                    $materiel->unite ?? self::NO_UNIT,
                    $materiel->interventions,
                    (string) (float) $materiel->total,
                    (string) (float) $materiel->maximum,
                    (int) $materiel->fractional,
                ])->all()
            );

            return ['materiels' => $materiels, 'units' => $units];
        }, $requestedSis === [] ? null : $requestedSis);

        $this->printUnitSummary($resultsBySis);
        $this->printLitreHints($resultsBySis);

        return self::SUCCESS;
    }

    /**
     * Matériels ayant au moins une ligne dans `intervention_materiel`, triés par désignation.
     *
     * @return Collection<int, object{designation: string, unite: ?string, abreviation: ?string, interventions: int, total: string, maximum: string, fractional: int}>
     */
    private function usedMateriels(): Collection
    {
        return DB::table('intervention_materiel')
            ->join('materiels', 'materiels.id', '=', 'intervention_materiel.materiel_id')
            ->leftJoin('type_unites', 'type_unites.id', '=', 'materiels.type_unite_id')
            ->groupBy('materiels.id', 'materiels.designation', 'type_unites.unite', 'type_unites.abreviation')
            ->orderBy('materiels.designation')
            ->get([
                'materiels.designation',
                'type_unites.unite',
                'type_unites.abreviation',
                DB::raw('COUNT(DISTINCT intervention_materiel.intervention_id) as interventions'),
                DB::raw('SUM(intervention_materiel.quantite) as total'),
                DB::raw('MAX(intervention_materiel.quantite) as maximum'),
                DB::raw('SUM(intervention_materiel.quantite <> FLOOR(intervention_materiel.quantite)) as fractional'),
            ]);
    }

    /**
     * Nombre d'interventions distinctes par unité : une intervention qui utilise
     * deux matériels de la même unité ne compte qu'une fois.
     *
     * @return array<string, int>
     */
    private function interventionCountByUnit(): array
    {
        return DB::table('intervention_materiel')
            ->join('materiels', 'materiels.id', '=', 'intervention_materiel.materiel_id')
            ->leftJoin('type_unites', 'type_unites.id', '=', 'materiels.type_unite_id')
            ->groupBy('type_unites.unite')
            ->get([
                'type_unites.unite',
                DB::raw('COUNT(DISTINCT intervention_materiel.intervention_id) as interventions'),
            ])
            ->mapWithKeys(fn (object $unit): array => [$unit->unite ?? self::NO_UNIT => (int) $unit->interventions])
            ->all();
    }

    /**
     * @param array<string, array{materiels: Collection<int, object>, units: array<string, int>}> $resultsBySis
     */
    private function printUnitSummary(array $resultsBySis): void
    {
        $summary = [];
        foreach ($resultsBySis as $sis => $result) {
            foreach ($result['materiels'] as $materiel) {
                $unit = $materiel->unite ?? self::NO_UNIT;
                $summary[$unit] ??= ['materiels' => 0, 'interventions' => 0, 'sis' => []];
                $summary[$unit]['materiels']++;
                $summary[$unit]['sis'][$sis] = true;
            }
            foreach ($result['units'] as $unit => $interventions) {
                $summary[$unit]['interventions'] += $interventions;
            }
        }

        if ($summary === []) {
            return;
        }

        ksort($summary);
        $this->line('Unités, tous SIS confondus :');
        $this->table(
            ['Unité', 'Matériels', 'Interventions', 'SIS'],
            array_map(
                fn (string $unit, array $totals): array => [$unit, $totals['materiels'], $totals['interventions'], count($totals['sis'])],
                array_keys($summary),
                $summary
            )
        );
    }

    /**
     * @param array<string, array{materiels: Collection<int, object>, units: array<string, int>}> $resultsBySis
     */
    private function printLitreHints(array $resultsBySis): void
    {
        $rows = [];
        foreach ($resultsBySis as $sis => $result) {
            foreach ($result['materiels'] as $materiel) {
                $reasons = array_keys(array_filter([
                    'unité litre' => Str::contains($materiel->unite ?? '', 'litre', ignoreCase: true)
                        || in_array(Str::lower($materiel->abreviation ?? ''), ['l', 'lt'], true),
                    'désignation' => preg_match(self::LITRE_DESIGNATION, $materiel->designation) === 1,
                    'quantités non entières' => (int) $materiel->fractional > 0,
                ]));

                if ($reasons !== []) {
                    $rows[] = [$sis, $materiel->designation, implode(', ', $reasons)];
                }
            }
        }

        if ($rows === []) {
            $this->info('Aucun indice d\'une unité litre');

            return;
        }

        $this->line('Indices d\'une unité litre :');
        $this->table(['SIS', 'Matériel', 'Indice'], $rows);
    }
}
