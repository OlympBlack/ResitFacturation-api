<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute le mode de paiement (indispensable au payload e-MCF) et les
     * informations AIB à la facture.
     */
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->string('mode_paiement', 30)->default('espèce')->after('reference_origine');
            $table->unsignedBigInteger('type_aib_id')->nullable()->after('mode_paiement');
            $table->decimal('taux_aib', 5, 2)->default(0)->after('type_aib_id');
            $table->decimal('montant_aib', 15, 2)->default(0)->after('taux_aib');

            $table->foreign('type_aib_id')->references('id')->on('types_aib')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropForeign(['type_aib_id']);
            $table->dropColumn(['mode_paiement', 'type_aib_id', 'taux_aib', 'montant_aib']);
        });
    }
};
