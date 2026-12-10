<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_morales', function (Blueprint $table) {
            $table->id();
            $table->string('raison_sociale', 255);
            $table->string('ifu', 50)->unique()->nullable();
            $table->string('email', 255)->nullable();
            $table->string('telephone', 50)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('ville', 100)->nullable();
            $table->string('code_postal', 20)->nullable();
            $table->string('siret', 20)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_morales');
    }
};