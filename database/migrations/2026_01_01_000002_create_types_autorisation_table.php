<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_autorisation', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('libelle');
            $table->string('famille', 20)->index();
            $table->string('suffixe_numero', 60);
            $table->string('serie_numero', 60)->index();
            $table->unsignedTinyInteger('longueur_numero')->default(4);
            $table->boolean('remise_zero_annuelle')->default(true);
            $table->unsignedSmallInteger('validite_jours')->nullable();
            $table->unsignedTinyInteger('niveaux_validation')->default(2);
            $table->string('modele_document', 120)->nullable();
            $table->boolean('suivi_quota')->default(false);
            $table->json('schema_champs')->nullable();
            $table->string('classement', 20)->nullable();
            $table->foreignId('poste_id')->nullable()->constrained('postes')->restrictOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('types_autorisation');
    }
};
