<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caisse_articles', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 255);
            $table->decimal('montant', 15, 2); // montant par défaut/HT selon le groupe
            $table->string('tax_group', 5)->nullable(); // A..F (groupe fiscal DGI)
            $table->unsignedBigInteger('groupe_facturation_id')->nullable();
            $table->boolean('actif')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->foreign('groupe_facturation_id')->references('id')->on('groupes_facturation')->nullOnDelete();

            $table->index('actif');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caisse_articles');
    }
};