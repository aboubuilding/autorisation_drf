<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operateurs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type_personne', 20)->default('etablissement');
            $table->string('raison_sociale')->index();
            $table->string('qualite', 60)->nullable();
            $table->string('civilite_directeur', 20)->nullable();
            $table->string('nom_directeur')->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('telephone_2', 40)->nullable();
            $table->string('domicile')->nullable();
            $table->string('sous_couvert_de')->nullable();
            $table->string('adresse')->nullable();
            $table->string('email')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operateurs');
    }
};
