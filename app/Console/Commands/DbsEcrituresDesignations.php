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
 *   (la localité "-" et les parenthèses vides sont retirées : "- () Slow - UP" → "Slow - UP")
 * - fiche de travail : "Type - description" → "Type, description"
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

    protected $signature = 'dbs:ecritures-designations {--sis=* : Limiter à ces SIS}';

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

        Sis::each(function (string $sis): void {
            $evenements = $this->reprendreEvenements();
            $travaux = $this->reprendreTravaux();
            $this->info("SIS {$sis} : {$evenements} écriture(s) d'événement, {$travaux} écriture(s) de fiche de travail");
        }, $sisDemandes === [] ? null : $sisDemandes);

        return self::SUCCESS;
    }

    private function reprendreEvenements(): int
    {
        $modifiees = 0;

        DB::table('ecritures')
            ->where(fn($query) => $query->whereNotNull('exercice_id')->orWhereNotNull('intervention_id'))
            ->where('designation', 'like', '% (%')
            ->select(['id', 'designation'])
            ->chunkById(1000, function ($ecritures) use (&$modifiees) {
                foreach ($ecritures as $ecriture) {
                    if (preg_match(self::ANCIEN_FORMAT_EVENEMENT, $ecriture->designation, $matches) !== 1) {
                        continue;
                    }
                    $localite = trim($matches[1]);
                    $parenthese = trim($matches[2]);
                    $suite = trim($matches[3] ?? '');
                    $tete = trim(($localite === '-' ? '' : $localite) . ($parenthese === '' ? '' : " ({$parenthese})"));
                    $designation = implode(', ', array_filter([$tete, $suite], fn(string $part) => $part !== ''));

                    if ($designation !== $ecriture->designation) {
                        DB::table('ecritures')->where('id', $ecriture->id)->update(['designation' => $designation]);
                        $modifiees++;
                    }
                }
            });

        return $modifiees;
    }

    private function reprendreTravaux(): int
    {
        $modifiees = 0;

        foreach (['designation', 'complement'] as $colonne) {
            $modifiees += DB::update("
                UPDATE ecritures
                JOIN travaux ON travaux.id = ecritures.travail_id
                JOIN travail_types ON travail_types.id = travaux.travail_type_id
                SET ecritures.{$colonne} = CONCAT_WS(', ', NULLIF(TRIM(travail_types.designation), ''), NULLIF(TRIM(travaux.designation), ''))
                WHERE ecritures.{$colonne} = CONCAT(travail_types.designation, ' - ', travaux.designation)
            ");
        }

        return $modifiees;
    }
}
