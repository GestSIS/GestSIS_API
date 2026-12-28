<?php

namespace App\Console\Commands;

use App\Domaine\Business\ImputationBusiness;
use App\Domaine\Business\Materiel\MaterielTypeBusiness;
use App\Domaine\Business\Materiel\TreeOrder;
use App\Models\Article;
use App\Models\AvsParam;
use App\Models\Commune;
use App\Models\Decompte;
use App\Models\Ecriture;
use App\Models\Emplacement;
use App\Models\Fonction;
use App\Models\Grade;
use App\Models\Localite;
use App\Models\LocaliteSis;
use App\Models\Sms;
use App\Models\SmsNumero;
use App\Models\ConvocationParam;
use App\Models\MaterielEventType;
use App\Models\MaterielType;
use App\Models\StatFederal;
use App\Models\TuyauDiametre;
use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DbsFix extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dbs:fix';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        Sis::each(function ($db) {
            printf("Fix db=" . Sis::connection($db) . "\n");

            // Numérote les emplacements de 1 à n dans l'ordre de l'arbre, en gardant l'ordre
            // actuel dans chaque parent. Peut être relancé sans effet.
            TreeOrder::renumber(Emplacement::class);

            // Libellés des statistiques fédérales sur le formulaire de l'ECA
            $descriptions = [
                1 => 'Lutte contre le feu',
                2 => 'Evènements dus à la nature',
                3 => 'Secours routier',
                4 => 'Assistance technique',
                5 => 'Défense hydrocarbure',
                6 => 'Défense chimique incl. Interventions B',
                7 => 'Défense radioprotection',
                8 => 'Intervention dans le domaine ferroviaire',
                9 => 'Installation de détection automatique (IDA) sans intervention et fausses alarmes',
                10 => 'Diverses interventions (lié à une alarme)',
                11 => 'Prestations de service',
            ];
            foreach ($descriptions as $id => $description) {
                StatFederal::where('id', $id)->update(['description' => $description]);
            }

            // L'adjudant est un sous-officier
            Grade::where('designation', 'Adjudant')->update(['groupe' => Grade::GROUPE_SOUS_OFFICIER]);

            // Grade « Capitaine instructeur », placé juste au-dessus de Capitaine : le formulaire de l'ECA
            // retient le grade au tri le plus élevé. Rien à faire si le SIS a déjà un grade d'instructeur.
            $triCapitaine = Grade::where('designation', 'Capitaine')->max('tri');
            if ($triCapitaine === null) {
                printf("Aucun grade Capitaine : grade Capitaine instructeur non créé\n");
            } elseif (!Grade::where('groupe', Grade::GROUPE_INSTRUCTEUR)->exists()) {
                // Libère la place si un grade (Major) la prend déjà
                if (Grade::where('tri', $triCapitaine + 1)->exists()) {
                    Grade::where('tri', '>', $triCapitaine)->increment('tri');
                }
                Grade::create([
                    'designation' => 'Capitaine instructeur',
                    'abreviation' => 'Cap instr',
                    'groupe' => Grade::GROUPE_INSTRUCTEUR,
                    'tri' => $triCapitaine + 1,
                ]);
            }

            printf("\n");
        });
        printf("Migrating done\n");
        return 0;
    }
}
