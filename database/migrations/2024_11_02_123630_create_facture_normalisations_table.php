<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facture_normalisations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facture_id');
            $table->unsignedInteger('tentative')->default(1);
            $table->string('environnement', 10)->default('test'); // test | prod
            $table->string('e_mcf_nim', 20)->nullable();
            $table->longText('request_json')->nullable();
            $table->longText('response_json')->nullable();
            $table->string('uid', 64)->nullable();
            $table->string('statut', 20); // en_attente, confirmee, annulee, expiree, rejetee, erreur_reseau, erreur_api, ecart_totaux
            $table->string('code_meccef_dgi', 64)->nullable();
            $table->longText('qr_code')->nullable();
            $table->string('counters', 32)->nullable();
            $table->string('dgi_datetime', 32)->nullable();
            $table->string('error_code', 20)->nullable();
            $table->text('error_desc')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->foreign('facture_id')->references('id')->on('factures')->cascadeOnDelete();
            $table->unique(['facture_id', 'tentative']);
            $table->index('uid');
            $table->index('statut');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facture_normalisations');
    }
};