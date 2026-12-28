<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Libellé officiel de la statistique sur le formulaire 103 de l'ECA Jura (rempli par dbs:fix).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stat_federals', function (Blueprint $table) {
            $table->text('description')->nullable()->after('designation');
        });
    }

    public function down(): void
    {
        Schema::table('stat_federals', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
