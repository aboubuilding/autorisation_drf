<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents_entrants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('nom_fichier');
            $table->string('extension', 10);
            $table->string('chemin_source');
            $table->string('drive_file_id')->nullable();
            $table->string('deposant')->nullable();
            $table->char('sha256', 64)->index();
            $table->unsignedBigInteger('taille')->default(0);
            $table->dateTime('depose_le');
            $table->string('statut', 20)->default('nouveau')->index();
            $table->foreignId('type_transport_id')->nullable()->constrained('types_autorisation')->restrictOnDelete();
            $table->string('cas', 30)->nullable();
            $table->string('objet_type', 40)->nullable();
            $table->unsignedBigInteger('objet_id')->nullable();
            $table->text('motif_rejet')->nullable();
            $table->foreignId('traite_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('traite_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents_entrants');
    }
};
