<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module facturation des interventions.
 *
 * - Tarifs : une grille (ex : barème ECA Jura 2023) contient des tarifs (véhicule lourd, VPI,
 *   motopompe), et chaque tarif une ou plusieurs composantes : un prix par unité. L'unité
 *   décide de la quantité facturée (heures, km, pièces ou forfait).
 * - Préparation : `interventions.statut_facturation` dit s'il faut facturer, et sa ligne dans
 *   `intervention_facturations` comment. Le tarif choisi est porté par le véhicule, le matériel
 *   ou la fiche de travail, avec un statut par montant (`facturation*`) : null = pas sur la
 *   facture, 1 = facturé, 2 = offert. Ces colonnes ne sont écrites que par la facturation.
 * - Factures : une par intervention, en-tête et lignes copiés à l'émission, indépendants des
 *   tarifs et de la préparation. Une ligne = un montant ; celles d'un même véhicule, matériel ou
 *   travail sont regroupées par leur clé. La comptabilisation de la facture crée une écriture.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- Configuration des tarifs ---

        Schema::create('tarif_grilles', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->string('designation');
            $table->boolean('actif')->default(true);
        });

        Schema::create('tarifs', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->foreignId('tarif_grille_id')->constrained('tarif_grilles')->cascadeOnDelete();
            $table->smallInteger('section')->comment('0 = divers, 1 = personnel, 2 = véhicule, 3 = matériel, 4 = travail');
            $table->string('designation');
            $table->integer('tri')->default(0);
            $table->boolean('actif')->default(true);
        });

        Schema::create('tarif_composantes', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->foreignId('tarif_id')->constrained('tarifs')->cascadeOnDelete();
            $table->string('designation');
            $table->decimal('prix', 8, 2);
            $table->foreignId('type_unite_id')->constrained('type_unites');
            $table->integer('tri')->default(0);

            // Une composante au plus par unité : les statuts de facturation sont portés par unité
            $table->unique(['tarif_id', 'type_unite_id']);
        });

        // Une seule ligne par SIS : valeurs proposées à la création d'une préparation
        Schema::create('facturation_params', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->decimal('montant_forfait', 8, 2)->default(400);
            $table->integer('delai_paiement')->default(30)->comment('En jours');
            $table->foreignId('tarif_grille_id')->nullable()
                ->comment('Null si le SIS ne facture qu\'au forfait')
                ->constrained('tarif_grilles');
            $table->foreignId('compte_id')->constrained('comptes');
            $table->foreignId('ecriture_categorie_id')->constrained('ecriture_categories');
        });

        // --- Préparation de la facture d'une intervention ---

        Schema::table('interventions', function (Blueprint $table) {
            $table->smallInteger('statut_facturation')->default(0)->after('statut')
                ->comment('0 = à décider, 1 = à facturer, 2 = ne pas facturer, 3 = facturée');
        });

        // Les interventions antérieures au module ne sont pas à décider une par une
        DB::table('interventions')->update(['statut_facturation' => 2]);

        Schema::table('intervention_vehicule', function (Blueprint $table) {
            $table->foreignId('tarif_id')->nullable()->comment('Null = non facturé')->constrained('tarifs');
            $table->smallInteger('facturation_base')->nullable()->comment('Forfait : 1 = facturé, 2 = offert');
            $table->smallInteger('facturation_heures')->nullable()->comment('heures_engagement : 1 = facturé, 2 = offert');
            $table->smallInteger('facturation_km')->nullable()->comment('km : 1 = facturé, 2 = offert');
        });

        // Pas de forfait pour le matériel : sa taxe de base se compte par pièce
        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->foreignId('tarif_id')->nullable()->comment('Null = non facturé')->constrained('tarifs');
            $table->smallInteger('facturation_quantite')->nullable()->comment('quantite : 1 = facturé, 2 = offert');
            $table->smallInteger('facturation_heures')->nullable()->comment('heures_utilisation : 1 = facturé, 2 = offert');
        });

        Schema::table('travaux', function (Blueprint $table) {
            $table->foreignId('tarif_id')->nullable()->comment('Null = coût effectif, si la fiche est facturée ou offerte')->constrained('tarifs');
            $table->smallInteger('facturation')->nullable()->comment('Null = non facturé, 1 = facturé, 2 = offert');
        });

        Schema::create('intervention_facturations', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->foreignId('intervention_id')->unique()->constrained('interventions')->cascadeOnDelete();

            $table->boolean('forfait')->default(false)->comment('Montant unique à la place de la facturation détaillée');
            $table->decimal('montant_forfait', 8, 2)->nullable();
            $table->string('designation_forfait')->nullable();

            $table->foreignId('tarif_grille_id')->nullable()
                ->comment('Null possible seulement au forfait')
                ->constrained('tarif_grilles');
            $table->foreignId('tarif_personnel_id')->nullable()
                ->comment('Null = coût effectif, si le personnel est facturé ou offert')
                ->constrained('tarifs');
            $table->smallInteger('facturation_personnel')->nullable()->comment('Null = non facturé, 1 = facturé, 2 = offert');

            $table->text('debiteur')->comment('Nom et adresse');
            $table->string('reference_debiteur')->nullable();
            $table->string('remarque')->nullable()->comment('Imprimée sur la facture');
            $table->foreignId('compte_id')->constrained('comptes');
            $table->integer('delai_paiement')->comment('En jours');
        });

        Schema::create('intervention_facturation_positions', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            // Noms de clés donnés : ceux par défaut dépassent les 64 caractères de MySQL
            $table->foreignId('intervention_facturation_id')
                ->constrained('intervention_facturations', indexName: 'facturation_positions_facturation_foreign')
                ->cascadeOnDelete();

            $table->string('titre')->nullable()->comment('Tarif à plusieurs prix : les positions qui se suivent avec le même titre sont regroupées');
            $table->string('designation');
            $table->text('complement')->nullable();
            $table->boolean('information')->default(false)->comment('À signaler, sans montant (ex : matériel endommagé)');
            $table->decimal('quantite', 8, 2)->nullable()->comment('Null pour une information');
            $table->foreignId('type_unite_id')->nullable()->constrained('type_unites');
            $table->decimal('prix', 8, 2)->nullable()->comment('Négatif pour un rabais, null pour une information');

            $table->string('justificatif_path')->nullable();
            $table->string('justificatif_filename')->nullable();
        });

        // --- Factures émises ---

        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->string('numero')->unique()->comment('Ex : 2026-0042, attribué à l\'émission');
            $table->foreignId('intervention_id')->unique()->constrained('interventions');
            $table->decimal('total', 8, 2)->comment('Somme des lignes facturées, sans les frais de rappel');
            $table->smallInteger('statut')->default(0)
                ->comment('-1 = annulée, 0 = émise, 1 = comptabilisée, 2 = payée, 3 = paiement comptabilisé');

            // En-tête copié de la préparation
            $table->text('debiteur')->comment('Nom et adresse');
            $table->string('reference_debiteur')->nullable();
            $table->string('remarque')->nullable();
            $table->foreignId('compte_id')->constrained('comptes');

            $table->date('date_emission');
            $table->date('date_echeance');
            $table->date('date_comptabilisation')->nullable();

            $table->date('date_paiement')->nullable();
            $table->decimal('montant_paiement', 8, 2)->nullable();
            $table->string('reference_paiement')->nullable();
            $table->date('date_comptabilisation_paiement')->nullable();

            $table->date('date_annulation')->nullable();
        });

        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->integer('tri');
            $table->smallInteger('section')->comment('Comme tarifs.section, -1 = forfait');

            // Regroupement : une de ces clés au plus
            $table->foreignId('intervention_vehicule_id')->nullable()->constrained('intervention_vehicule');
            $table->foreignId('intervention_materiel_id')->nullable()->constrained('intervention_materiel');
            $table->foreignId('travail_id')->nullable()->constrained('travaux');

            $table->string('titre')->nullable()->comment('Titre du groupe (ex : Tonne-pompe TP 1), null pour une ligne seule');
            $table->string('designation');
            $table->text('complement')->nullable();
            $table->decimal('quantite', 8, 2)->nullable();
            $table->foreignId('type_unite_id')->nullable()->constrained('type_unites');
            $table->decimal('prix', 8, 2)->nullable()->comment('Null = coût effectif ou information');
            $table->decimal('total', 8, 2)->comment('Valeur de la ligne, même offerte ; 0 pour une information');
            $table->smallInteger('facturation')->nullable()->comment('Null = information, 1 = facturé, 2 = offert');
        });

        Schema::create('facture_rappels', function (Blueprint $table) {
            $table->id();
            $table->timestamps();

            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->date('date');
            $table->integer('delai')->comment('Nouveau délai en jours, depuis la date du rappel');
            $table->decimal('frais', 8, 2)->default(0);
        });

        // Écriture créée à la comptabilisation de la facture. Son intervention_id reste null : sinon elle
        // compterait dans le coût effectif du personnel et disparaîtrait en annulant l'imputation
        Schema::table('ecritures', function (Blueprint $table) {
            $table->foreignId('facture_id')->nullable()->constrained('factures');
        });
    }

    public function down(): void
    {
        Schema::table('ecritures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facture_id');
        });

        Schema::dropIfExists('facture_rappels');
        Schema::dropIfExists('facture_lignes');
        Schema::dropIfExists('factures');

        Schema::dropIfExists('intervention_facturation_positions');
        Schema::dropIfExists('intervention_facturations');

        Schema::table('travaux', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tarif_id');
            $table->dropColumn('facturation');
        });

        Schema::table('intervention_materiel', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tarif_id');
            $table->dropColumn(['facturation_quantite', 'facturation_heures']);
        });

        Schema::table('intervention_vehicule', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tarif_id');
            $table->dropColumn(['facturation_base', 'facturation_heures', 'facturation_km']);
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->dropColumn('statut_facturation');
        });

        Schema::dropIfExists('facturation_params');
        Schema::dropIfExists('tarif_composantes');
        Schema::dropIfExists('tarifs');
        Schema::dropIfExists('tarif_grilles');
    }
};
