<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La quantité d'une ligne de matériel devient toujours un nombre d'éléments, et les heures
 * d'utilisation ont leur propre colonne. L'unité du type disparaît : le type indique
 * seulement si ses heures sont saisies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materiel_types', function (Blueprint $table) {
            $table->boolean('a_heures_utilisation')->default(false)->comment('Heures d\'utilisation saisies en intervention');
            $table->dropConstrainedForeignId('type_unite_id');
        });
        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->decimal('heures_utilisation', 6, 2)->nullable()->comment('Total pour tous les éléments de la ligne');
        });
    }

    public function down(): void
    {
        if (DB::table('intervention_materiel')->whereNotNull('heures_utilisation')->exists()) {
            throw new RuntimeException('Des lignes de matériel ont des heures d\'utilisation : elles seraient perdues.');
        }

        Schema::table('materiel_types', function (Blueprint $table) {
            $table->foreignId('type_unite_id')->default(1)->constrained('type_unites');
            $table->dropColumn('a_heures_utilisation');
        });
        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->dropColumn('heures_utilisation');
        });
    }
};
