<?php

namespace App\Console\Commands;

use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reprend au nouveau format la désignation des écritures déjà générées :
 *
 * - exercice : "Localité (lieu) désignation" → "Localité (lieu), désignation"
 * - intervention : "Localité (type) lieu" → "Localité (type), lieu"
 *   (parenthèses vides retirées ; avec la localité "-", elle est retirée et le contenu des
 *   parenthèses est repris sans parenthèses : "- () Slow - UP" → "Slow - UP",
 *   "- (Hangar) Formation" → "Hangar, Formation")
 * - écriture déjà reprise sans localité : "(Hangar), Formation" → "Hangar, Formation"
 * - fiche de travail : "Type - description" → "Type, description" ("Type - -" → "Type")
 *
 * Seules les valeurs encore à l'ancien format sont modifiées : la commande peut être relancée et
 * une désignation saisie à la main n'est pas touchée.
 */
class DbsEcrituresDesignations extends Command
{
    /**
     * Ancien format d'un événement : localité (sans virgule ni parenthèse), parenthèses
     * (sans parenthèse imbriquée), puis la suite séparée par un espace.
     */
    private const ANCIEN_FORMAT_EVENEMENT = '/^([^,()]*?) \(([^()]*)\)(?: (.*))?$/s';

    /**
     * Désignation déjà reprise avec la localité "-", dont le contenu des parenthèses doit être
     * repris sans parenthèses : "(lieu), suite" ou "(type)".
     */
    private const FORMAT_SANS_LOCALITE = '/^\(([^()]*)\)(?:, (.*))?$/s';

    protected $signature = 'dbs:ecritures-designations
        {--sis=* : Limiter à ces SIS}
        {--dry-run : Afficher les modifications sans les enregistrer}';

    protected $description = 'Reprend au nouveau format la désignation des écritures des événements et fiches de travail';

    public function handle(): int
    {
        $sisDemandes = $this->option('sis');
        foreach ($sisDemandes as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }
        $dryRun = (bool) $this->option('dry-run');

        Sis::each(function (string $sis) use ($dryRun): void {
            $modifications = [...$this->modificationsEvenements(), ...$this->modificationsTravaux()];

            if ($modifications === []) {
                $this->info("SIS {$sis} : aucune écriture à reprendre");

                return;
            }

            $this->warn("SIS {$sis} : " . count($modifications) . ' écriture(s) ' . ($dryRun ? 'à reprendre (dry run)' : 'reprise(s)'));
            $this->table(['ID', 'Champ', 'Avant', 'Après'], $modifications);

            if ($dryRun) {
                return;
            }
            DB::transaction(function () use ($modifications) {
                foreach ($modifications as [$id, $colonne, , $apres]) {
                    DB::table('ecritures')->where('id', $id)->update([$colonne => $apres]);
                }
            });
        }, $sisDemandes === [] ? null : $sisDemandes);

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string, 3: string}>
     */
    private function modificationsEvenements(): array
    {
        $modifications = [];

        DB::table('ecritures')
            ->where(fn($query) => $query->whereNotNull('exercice_id')->orWhereNotNull('intervention_id'))
            ->where(fn($query) => $query->where('designation', 'like', '% (%')->orWhere('designation', 'like', '(%'))
            ->select(['id', 'designation'])
            ->chunkById(1000, function ($ecritures) use (&$modifications) {
                foreach ($ecritures as $ecriture) {
                    if (preg_match(self::ANCIEN_FORMAT_EVENEMENT, $ecriture->designation, $matches) === 1) {
                        $localite = trim($matches[1]);
                        $parenthese = trim($matches[2]);
                        $suite = trim($matches[3] ?? '');
                    } elseif (preg_match(self::FORMAT_SANS_LOCALITE, $ecriture->designation, $matches) === 1) {
                        $localite = '-';
                        $parenthese = trim($matches[1]);
                        $suite = trim($matches[2] ?? '');
                    } else {
                        continue;
                    }
                    $tete = match (true) {
                        $localite === '-' => $parenthese,
                        $parenthese === '' => $localite,
                        default => "{$localite} ({$parenthese})",
                    };
                    $designation = implode(', ', array_filter([$tete, $suite], fn(string $part) => $part !== ''));

                    if ($designation !== $ecriture->designation) {
                        $modifications[] = [$ecriture->id, 'designation', $ecriture->designation, $designation];
                    }
                }
            });

        return $modifications;
    }

    /**
     * @return array<int, array{0: int, 1: string, 2: string, 3: string}>
     */
    private function modificationsTravaux(): array
    {
        $modifications = [];

        foreach (['designation', 'complement'] as $colonne) {
            $lignes = DB::select("
                SELECT ecritures.id, ecritures.{$colonne} AS avant,
                    CONCAT_WS(', ', NULLIF(TRIM(travail_types.designation), ''), NULLIF(NULLIF(TRIM(travaux.designation), ''), '-')) AS apres
                FROM ecritures
                JOIN travaux ON travaux.id = ecritures.travail_id
                JOIN travail_types ON travail_types.id = travaux.travail_type_id
                WHERE ecritures.{$colonne} = CONCAT(travail_types.designation, ' - ', travaux.designation)
            ");
            foreach ($lignes as $ligne) {
                $modifications[] = [$ligne->id, $colonne, $ligne->avant, $ligne->apres];
            }
        }

        return $modifications;
    }
}
