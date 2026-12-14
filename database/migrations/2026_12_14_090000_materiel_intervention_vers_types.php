<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le matériel d'intervention passe de la table `materiels` aux types de matériel.
 * Pendant la transition, une ligne porte soit `materiel_id` (ancien matériel),
 * soit `materiel_type_id`. Un véhicule engagé gagne ses heures et ses km.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materiel_types', function (Blueprint $table) {
            $table->boolean('disponible_intervention')->default(false)->comment('Proposé dans le matériel des interventions');
            // 1 = pièce (ImputationBusiness::UNITE_PIECE)
            $table->foreignId('type_unite_id')->default(1)->constrained('type_unites');
        });

        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->unsignedBigInteger('materiel_id')->nullable()->change();
            $table->foreignId('materiel_type_id')->nullable()->constrained('materiel_types');
            $table->unique(['intervention_id', 'materiel_type_id']);
        });

        Schema::table('intervention_vehicule', function (Blueprint $table) {
            $table->decimal('heures_engagement', 5, 2)->nullable()->comment('Temps sur le lieu');
            $table->decimal('km', 6, 1)->nullable()->comment('Aller-retour');
        });
    }

    public function down(): void
    {
        if (DB::table('intervention_materiel')->whereNotNull('materiel_type_id')->exists()) {
            throw new RuntimeException('Des lignes de matériel référencent un type : elles perdraient leur matériel.');
        }

        Schema::table('intervention_vehicule', function (Blueprint $table) {
            $table->dropColumn(['heures_engagement', 'km']);
        });

        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->dropForeign(['materiel_type_id']);
            $table->dropForeign(['intervention_id']);
            $table->dropUnique(['intervention_id', 'materiel_type_id']);
            $table->dropColumn('materiel_type_id');
            $table->unsignedBigInteger('materiel_id')->nullable(false)->change();
            $table->foreign('intervention_id')->references('id')->on('interventions');
        });

        Schema::table('materiel_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('type_unite_id');
            $table->dropColumn('disponible_intervention');
        });
    }
};
