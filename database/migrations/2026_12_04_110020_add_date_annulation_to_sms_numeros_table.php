<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date d'annulation chez ASPSMS d'un destinataire d'un SMS programmé, avant son envoi.
 * Suivie par destinataire pour pouvoir n'annuler que certains numéros (ex. sapeur qui quitte le SIS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_numeros', function (Blueprint $table) {
            $table->dateTime('date_annulation')->nullable()->after('transaction_reference');
        });
    }

    public function down(): void
    {
        Schema::table('sms_numeros', function (Blueprint $table) {
            $table->dropColumn('date_annulation');
        });
    }
};
