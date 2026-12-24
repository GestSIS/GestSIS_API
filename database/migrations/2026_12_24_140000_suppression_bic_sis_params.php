<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La banque du SIS se déduit de son IBAN dans le fichier de paiement ISO 20022.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_params', function (Blueprint $table) {
            $table->dropColumn('bic');
        });
    }

    public function down(): void
    {
        Schema::table('sis_params', function (Blueprint $table) {
            $table->string('bic')->default('');
        });
    }
};
