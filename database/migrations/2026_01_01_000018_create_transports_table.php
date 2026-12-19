<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('type_transport_id')->constrained('types_autorisation')->restrictOnDelete();
            $table->foreignId('autorisation_importation_id')->nullable()->constrained('autorisations_source')->restrictOnDelete();
            $table->foreignId('quittance_id')->nullable()->constrained('quittances')->restrictOnDelete();
            $table->foreignId('operateur_id')->nullable()->constrained('operateurs')->restrictOnDelete();
            $table->foreignId('itineraire_id')->nullable()->constrained('itineraires')->restrictOnDelete();
            $table->text('itineraire_texte')->nullable();
            $table->string('vehicule')->nullable();
            $table->foreignId('prefecture_suivi_id')->nullable()->constrained('structures_suivi')->restrictOnDelete();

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
                $table->unique(['type_transport_id', 'annee', 'numero_seq']);
                $table->unique(['annee', 'numero_complet']);

            $table->index(['autorisation_importation_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transports');
    }
};
