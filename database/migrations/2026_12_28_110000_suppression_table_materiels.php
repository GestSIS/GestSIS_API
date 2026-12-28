<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fin de la migration du matériel d'intervention vers les types de matériel :
 * chaque ligne porte un type, l'ancienne table `materiels` disparaît.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('intervention_materiel')->whereNotNull('materiel_id')->exists()) {
            throw new RuntimeException('Des lignes de matériel référencent encore un ancien matériel : terminer la migration avant de supprimer la table materiels.');
        }

        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->dropForeign(['materiel_id']);
            $table->dropUnique(['materiel_id', 'intervention_id']);
            $table->dropColumn('materiel_id');
            $table->unsignedBigInteger('materiel_type_id')->nullable(false)->change();
        });

        Schema::dropIfExists('materiels');
    }

    public function down(): void
    {
        // Table vide : les anciens matériels ne sont pas restaurés.
        Schema::create('materiels', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamps();

            $table->string('designation');
            $table->integer('statut');
            $table->integer('tri');
            $table->decimal('forfait');
            $table->decimal('unite');

            $table->bigInteger('type_unite_id')->unsigned()->nullable();
            $table->foreign('type_unite_id')->references('id')->on('type_unites');
        });

        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->unsignedBigInteger('materiel_type_id')->nullable()->change();
            $table->unsignedBigInteger('materiel_id')->nullable()->after('quantite');
            $table->foreign('materiel_id')->references('id')->on('materiels');
            $table->unique(['materiel_id', 'intervention_id']);
        });
    }
};
