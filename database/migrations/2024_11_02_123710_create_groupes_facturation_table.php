<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groupes_facturation', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('libelle');
            $table->boolean('is_taxable')->default(false);
            $table->decimal('taux_tva', 5, 2)->nullable()->default(0);
            $table->boolean('actif')->default(true);
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('groupes_facturation');
    }
};