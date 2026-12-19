<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('designation_longue');
            $table->string('libelle_court');
            $table->string('essence')->nullable();
            $table->string('unite', 30)->default('pièce');
            $table->unsignedSmallInteger('ordre_phrase')->default(1);
            $table->unsignedSmallInteger('ordre_detail')->default(1);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produits');
    }
};
