<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('type_factures', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('libelle');
            $table->string('code_dgi')->default('FV'); // FV, EV, FA, EA
            $table->text('description')->nullable();
            $table->boolean('taxable')->default(true);
            $table->json('rubriques')->nullable();
            $table->boolean('actif')->default(true);
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index('actif');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('type_factures');
    }
};