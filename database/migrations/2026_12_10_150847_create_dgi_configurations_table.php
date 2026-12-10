<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dgi_configurations', function (Blueprint $table) {
            $table->id();
            $table->string('libelle');
            $table->string('environnement', 10)->default('test'); // test | prod
            $table->string('url_facturation');
            $table->string('url_information');
            $table->string('ifu')->nullable();
            $table->string('nim', 20)->nullable(); // NIM de l'e-MCF
            $table->text('token_chiffre')->nullable(); // jeton JWT chiffré (cast encrypted)
            $table->string('shop_name')->nullable();
            $table->string('shop_address')->nullable();
            $table->boolean('simulateur')->default(true); // repli hors-ligne
            $table->boolean('actif')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index('actif');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dgi_configurations');
    }
};
