<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autorisations_coupe', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('type_autorisation_id')->constrained('types_autorisation')->restrictOnDelete();
            $table->foreignId('beneficiaire_id')->nullable()->constrained('operateurs')->restrictOnDelete();
            $table->foreignId('autorisation_origine_id')->nullable()->constrained('autorisations_coupe')->restrictOnDelete();
            $table->unsignedInteger('nb_pieds')->nullable();
            $table->decimal('volume_m3', 12, 3)->nullable();
            $table->decimal('superficie_ha', 12, 2)->nullable();
            $table->string('lieu_dit')->nullable();
            $table->string('commune')->nullable();
            $table->string('prefecture')->nullable()->index();
            $table->string('region')->nullable();
            $table->boolean('plantation_privee')->default(false);
            $table->json('donnees')->nullable();

                $table->unsignedSmallInteger('annee')->nullable();
                $table->unsignedInteger('numero_seq')->nullable();
                $table->string('numero_complet', 80)->nullable();
                $table->string('statut', 20)->default('brouillon')->index();
                $table->date('date_signature')->nullable()->index();
                $table->date('date_expiration')->nullable()->index();
                $table->foreignId('signataire_id')->nullable()->constrained('signataires')->restrictOnDelete();
                $table->foreignId('valide_par')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('valide_le', 6)->nullable()->index();
                $table->unsignedInteger('nb_impressions')->default(0);
                $table->dateTime('derniere_impression_le')->nullable();
                $table->text('motif_annulation')->nullable();
                $table->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('annule_le')->nullable();
                $table->string('source', 20)->default('application')->index();
                $table->boolean('verifie')->default(false);
                $table->string('poste_id', 40)->nullable()->index();
                $table->string('chemin_archive')->nullable();
                $table->char('sha256_pdf', 64)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['type_autorisation_id', 'annee', 'numero_seq']);
                $table->unique(['annee', 'numero_complet']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autorisations_coupe');
    }
};
