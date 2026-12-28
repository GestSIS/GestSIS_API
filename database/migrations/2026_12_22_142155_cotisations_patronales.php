<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cotisations payées par l'employeur seul lors des décomptes : allocations familiales et
 * formation professionnelle sur le salaire soumis à l'AVS, frais d'administration sur les
 * cotisations AVS/AI/APG. Taux en fraction (0.0275 = 2.75 %), 0 = pas de cotisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('avs_params', function (Blueprint $table) {
            $table->decimal('taux_af', 6, 5)->default(0);
            $table->decimal('taux_formation_professionnelle', 6, 5)->default(0);
            $table->decimal('taux_frais_administration', 6, 5)->default(0);
        });

        Schema::table('decomptes', function (Blueprint $table) {
            $table->decimal('af_total')->default(0);
            $table->decimal('formation_professionnelle_total')->default(0);
            $table->decimal('frais_administration_avs_total')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('avs_params', function (Blueprint $table) {
            $table->dropColumn(['taux_af', 'taux_formation_professionnelle', 'taux_frais_administration']);
        });

        Schema::table('decomptes', function (Blueprint $table) {
            $table->dropColumn(['af_total', 'formation_professionnelle_total', 'frais_administration_avs_total']);
        });
    }
};
