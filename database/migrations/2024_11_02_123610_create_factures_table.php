<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable()->index();
            $table->unsignedSmallInteger('exercice')->nullable();
            $table->string('statut', 20)->default('brouillon'); // brouillon, emise, annulee
            $table->string('statut_paiement', 20)->default('impaye'); // impaye, partiel, paye
            $table->string('objet')->nullable();
            $table->unsignedBigInteger('type_facture_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('client_type', 10)->nullable(); // physique | moral
            $table->string('reference_origine', 24)->nullable();

            $table->decimal('montant_ht', 15, 2)->default(0);
            $table->decimal('tva', 15, 2)->default(0);
            $table->decimal('montant_ttc', 15, 2)->default(0);
            $table->decimal('remise', 15, 2)->default(0);
            $table->decimal('montant_total', 15, 2)->default(0);
            $table->decimal('montant_acompte', 15, 2)->default(0);
            $table->decimal('montant_restant', 15, 2)->default(0);
            $table->decimal('frais_gestion', 15, 2)->default(0);

            $table->date('date_emission')->nullable();
            $table->date('date_echeance')->nullable();

            $table->foreign('type_facture_id')->references('id')->on('type_factures')->nullOnDelete();

            $table->index('exercice');
            $table->index('statut');
            $table->index('statut_paiement');

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factures');
    }
};
