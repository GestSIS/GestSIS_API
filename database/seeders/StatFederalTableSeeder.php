<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StatFederalTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(): void
    {
        DB::table('stat_federals')->insert([
            ['id' => 1, 'designation' => 'Lutte contre le feu', 'description' => 'Lutte contre le feu', 'tri' => 1, 'statut' => 1],
            ['id' => 2, 'designation' => 'Evénement dus à la nature', 'description' => 'Evènements dus à la nature', 'tri' => 2, 'statut' => 1],
            ['id' => 3, 'designation' => 'Secours routier', 'description' => 'Secours routier', 'tri' => 3, 'statut' => 1],
            ['id' => 4, 'designation' => 'Assistance technique', 'description' => 'Assistance technique', 'tri' => 4, 'statut' => 1],
            ['id' => 5, 'designation' => 'Défense hydrocarbure', 'description' => 'Défense hydrocarbure', 'tri' => 5, 'statut' => 1],
            ['id' => 6, 'designation' => 'Défense chimique', 'description' => 'Défense chimique incl. Interventions B', 'tri' => 6, 'statut' => 1],
            ['id' => 7, 'designation' => 'Défense radioprotection', 'description' => 'Défense radioprotection', 'tri' => 7, 'statut' => 1],
            ['id' => 8, 'designation' => 'Intervention dans le domaine ferroviaire', 'description' => 'Intervention dans le domaine ferroviaire', 'tri' => 8, 'statut' => 1],
            ['id' => 9, 'designation' => 'Fausses alarmes de détection incendie', 'description' => 'Installation de détection automatique (IDA) sans intervention et fausses alarmes', 'tri' => 9, 'statut' => 1],
            ['id' => 10, 'designation' => 'Interventions diverses', 'description' => 'Diverses interventions (lié à une alarme)', 'tri' => 10, 'statut' => 1],
            ['id' => 11, 'designation' => 'Interventions sans alarme', 'description' => 'Prestations de service', 'tri' => 11, 'statut' => 1],
        ]);
    }
}
