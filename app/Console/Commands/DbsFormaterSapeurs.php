<?php

namespace App\Console\Commands;

use App\Domaine\Business\SapeurBusiness;
use App\Models\Sapeur;
use App\Models\SapeurTelephone;
use App\Support\Sis;
use App\Support\Telephone;
use Illuminate\Console\Command;

class DbsFormaterSapeurs extends Command
{
    protected $signature = 'dbs:formater-sapeurs';

    protected $description = "Met en forme l'IBAN, le n° AVS et les téléphones des sapeurs (les valeurs invalides ne changent pas)";

    public function handle(): int
    {
        Sis::each(function (string $sis): void {
            $updatedSapeurs = 0;
            foreach (Sapeur::get(['id', 'iban', 'no_avs']) as $sapeur) {
                $sapeur->iban = SapeurBusiness::formatIban($sapeur->iban);
                $sapeur->no_avs = SapeurBusiness::formatAvs($sapeur->no_avs);
                if ($sapeur->isDirty()) {
                    // toBase() : une mise en forme automatique ne change pas la date de modification de la fiche
                    Sapeur::whereKey($sapeur->id)->toBase()->update($sapeur->getDirty());
                    $updatedSapeurs++;
                }
            }

            $updatedPhones = 0;
            foreach (SapeurTelephone::get(['id', 'numero']) as $telephone) {
                $telephone->numero = Telephone::format($telephone->numero);
                if ($telephone->isDirty()) {
                    SapeurTelephone::whereKey($telephone->id)->toBase()->update($telephone->getDirty());
                    $updatedPhones++;
                }
            }

            $this->info("SIS {$sis} : {$updatedSapeurs} fiche(s) et {$updatedPhones} téléphone(s) mis en forme");
        });

        return self::SUCCESS;
    }
}
