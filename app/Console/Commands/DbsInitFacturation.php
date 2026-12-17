<?php

namespace App\Console\Commands;

use App\Models\EcritureCategorie;
use App\Support\Sis;
use Database\Seeders\TarifTableSeeder;
use Illuminate\Console\Command;

/**
 * Ajoute à chaque SIS la catégorie comptable « Facturation » et les grilles de tarifs officielles.
 * Peut être relancée : les tarifs officiels déjà présents sont remis à jour (cf. TarifTableSeeder).
 */
class DbsInitFacturation extends Command
{
    protected $signature = 'dbs:init-facturation {--sis=* : Limiter à ces SIS}';

    protected $description = 'Ajoute la catégorie comptable « Facturation » et ajoute ou met à jour les grilles de tarifs officielles';

    public function handle(): int
    {
        $requestedSis = $this->option('sis');
        foreach ($requestedSis as $sis) {
            if (!Sis::isValid($sis)) {
                $this->error("SIS inconnu : {$sis}");

                return self::FAILURE;
            }
        }

        Sis::each(function (string $sis): void {
            $this->line("SIS {$sis}");

            $categorie = EcritureCategorie::firstOrCreate(
                ['designation' => 'Facturation'],
                ['tri' => EcritureCategorie::max('tri') + 1]
            );
            $this->info($categorie->wasRecentlyCreated ? 'Catégorie comptable ajoutée' : 'Catégorie comptable déjà présente');

            // --force : sans question en production
            $this->call('db:seed', ['--class' => TarifTableSeeder::class, '--force' => true]);
        }, $requestedSis === [] ? null : $requestedSis);

        return self::SUCCESS;
    }
}
