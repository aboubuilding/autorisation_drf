<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elements_import', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_id')->constrained('lots_import')->cascadeOnDelete();
            $table->string('chemin', 500);
            $table->string('nom_fichier');
            $table->string('extension', 10);
            $table->char('sha256', 64);
            $table->string('statut', 20)->default('a_analyser');
            $table->string('type_detecte', 60)->nullable();
            $table->json('donnees_extraites')->nullable();
            $table->json('anomalies')->nullable();
            $table->unsignedTinyInteger('score_confiance')->nullable();
            $table->foreignId('transport_id')->nullable()->constrained('transports')->restrictOnDelete();
            $table->foreignId('verifie_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('verifie_le')->nullable();
            $table->text('message_erreur')->nullable();
            $table->timestamps();
            $table->unique(['lot_id', 'sha256']);
            $table->index(['lot_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elements_import');
    }
};
