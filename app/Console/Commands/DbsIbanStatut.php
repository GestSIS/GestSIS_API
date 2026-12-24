<?php

namespace App\Console\Commands;

use App\Domaine\Business\SapeurBusiness;
use App\Models\Sapeur;
use App\Support\Sis;
use Illuminate\Console\Command;

class DbsIbanStatut extends Command
{
    protected $signature = 'dbs:iban-statut';

    protected $description = "Vérifie l'IBAN des actifs et des recrues et met à jour iban_statut (1 : valide, 0 : invalide ou vide)";

    public function handle(): int
    {
        Sis::each(function (string $sis): void {
            // Actifs (sapeur ou civil) et recrues (aucune mutation) : l'IBAN des inactifs n'est plus suivi
            [$valid, $invalid] = Sapeur::where('statut_sapeur', SapeurBusiness::STATUT_ACTIF)
                ->orWhere('statut_civil', SapeurBusiness::STATUT_ACTIF)
                ->orWhere(fn ($query) => $query->where('statut_sapeur', SapeurBusiness::STATUT_JAMAIS)
                    ->where('statut_civil', SapeurBusiness::STATUT_JAMAIS))
                ->get(['id', 'iban'])
                ->partition(fn (Sapeur $sapeur): bool => SapeurBusiness::ibanStatut($sapeur->iban) === 1);

            // toBase() : une vérification automatique ne change pas la date de modification de la fiche
            Sapeur::whereIn('id', $valid->modelKeys())->toBase()->update(['iban_statut' => 1]);
            Sapeur::whereIn('id', $invalid->modelKeys())->toBase()->update(['iban_statut' => 0]);

            $this->info("SIS {$sis} : {$invalid->count()} IBAN invalide(s) ou vide(s)");
        });

        return self::SUCCESS;
    }
}
