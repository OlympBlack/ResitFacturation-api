<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facture_id');
            $table->string('rubrique_code', 10)->nullable(); // ex. B, F
            $table->string('designation');
            $table->string('unite')->default('unité');
            $table->decimal('quantite', 12, 3)->default(1);
            $table->decimal('prix_unitaire', 15, 2); // PU TTC
            $table->string('tax_group', 5)->nullable(); // A..F (groupe fiscal DGI)
            $table->decimal('montant_ht', 15, 2)->default(0);
            $table->decimal('taux_tva', 5, 2)->default(0);
            $table->decimal('montant_tva', 15, 2)->default(0);
            $table->decimal('montant_ttc', 15, 2)->default(0);
            $table->unsignedBigInteger('source_paiement_id')->nullable(); // lien locative
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();

            $table->foreign('facture_id')->references('id')->on('factures')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facture_lignes');
    }
};