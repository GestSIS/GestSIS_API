<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identifiant ASPSMS (TransactionReferenceNumber) de chaque destinataire d'un SMS,
 * pour pouvoir annuler un envoi pas encore parti. Vide pour les SMS envoyés avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_numeros', function (Blueprint $table) {
            $table->string('transaction_reference')->nullable()->unique()->after('numero');
        });
    }

    public function down(): void
    {
        Schema::table('sms_numeros', function (Blueprint $table) {
            $table->dropUnique(['transaction_reference']);
            $table->dropColumn('transaction_reference');
        });
    }
};
