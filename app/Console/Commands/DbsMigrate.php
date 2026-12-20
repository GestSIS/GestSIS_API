<?php

namespace App\Console\Commands;

use App\Support\Sis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class DbsMigrate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dbs:migrate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate les bases de données';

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
            printf("DATABASE " . $db . "\n");
            printf("migrate\n");
            // Artisan::call('migrate:rollback --step=1 --force --no-interaction');
            $exitCode = Artisan::call('migrate --force --no-interaction');
            // Un échec sans exception ne renvoie qu'un code : l'ignorer laisserait le déploiement au vert
            if ($exitCode !== 0) {
                throw new RuntimeException("Migration en échec pour la base {$db} (code {$exitCode}) :\n" . Artisan::output());
            }
            printf("\n");
        });
        printf("Migrating done\n");
        return 0;
    }
}
