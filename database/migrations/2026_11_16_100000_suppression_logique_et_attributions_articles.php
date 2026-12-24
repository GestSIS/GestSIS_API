<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Suppression logique des articles et historique des attributions (phase 1).
 *
 * - `articles.statut` est remplacé par `supprime_le` (+ auteur et remarque) ;
 *   pour un véhicule, il devient `disponible_intervention`.
 * - `articles.attribution` / `retour` sont remplacés par `article_attributions`.
 * - `materiel_types.statut` et `couleurs.statut` permettent de désactiver un
 *   type ou une couleur qui n'est plus utilisé.
 *
 * Le down() recrée les anciennes colonnes et les remplit au mieux : les
 * attributions closes et les auteurs sont perdus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->date('supprime_le')->nullable();
            $table->foreignId('supprime_par_sapeur_id')->nullable()->constrained('sapeurs')->nullOnDelete();
            $table->text('remarque_suppression')->nullable();
            $table->foreignId('ajoute_par_sapeur_id')->nullable()->constrained('sapeurs')->nullOnDelete();
            $table->boolean('disponible_intervention')->default(true);
        });

        Schema::create('article_attributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->restrictOnDelete();
            $table->foreignId('sapeur_id')->constrained()->restrictOnDelete();
            $table->date('debut');
            $table->date('fin')->nullable();
            $table->foreignId('emplacement_retour_id')->nullable()->constrained('emplacements')->nullOnDelete();
            $table->foreignId('attribue_par_sapeur_id')->nullable()->constrained('sapeurs')->nullOnDelete();
            $table->foreignId('cloture_par_sapeur_id')->nullable()->constrained('sapeurs')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('materiel_types', function (Blueprint $table) {
            $table->boolean('statut')->default(true);
        });

        Schema::table('couleurs', function (Blueprint $table) {
            $table->boolean('statut')->default(true);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['statut', 'attribution', 'retour']);
            $table->dropForeign(['emplacement_id']);
            $table->foreign('emplacement_id')->references('id')->on('emplacements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropForeign(['emplacement_id']);
            $table->foreign('emplacement_id')->references('id')->on('emplacements');
            $table->date('attribution')->nullable()->default(null);
            $table->date('retour')->nullable()->default(null);
            $table->boolean('statut')->default(true);
        });

        DB::statement('UPDATE articles SET statut = (supprime_le IS NULL AND disponible_intervention = 1)');

        DB::statement(
            'UPDATE articles a JOIN article_attributions aa ON aa.article_id = a.id AND aa.fin IS NULL
             SET a.attribution = aa.debut'
        );

        // Article supprimé dont l'attribution a été close par la suppression : il
        // retrouve son ancien détenteur, comme avant la migration.
        DB::statement(
            'UPDATE articles a JOIN article_attributions aa ON aa.article_id = a.id AND aa.fin = GREATEST(aa.debut, a.supprime_le)
             SET a.sapeur_id = aa.sapeur_id, a.attribution = aa.debut
             WHERE a.supprime_le IS NOT NULL AND a.sapeur_id IS NULL'
        );

        Schema::drop('article_attributions');

        Schema::table('couleurs', function (Blueprint $table) {
            $table->dropColumn('statut');
        });

        Schema::table('materiel_types', function (Blueprint $table) {
            $table->dropColumn('statut');
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->dropForeign(['supprime_par_sapeur_id']);
            $table->dropForeign(['ajoute_par_sapeur_id']);
            $table->dropColumn([
                'supprime_le',
                'supprime_par_sapeur_id',
                'remarque_suppression',
                'ajoute_par_sapeur_id',
                'disponible_intervention',
            ]);
        });
    }
};
