<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lots_import', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('dossier_source');
            $table->foreignId('lance_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('debut_le')->nullable();
            $table->dateTime('fin_le')->nullable();
            $table->string('statut', 20)->default('inventaire')->index();
            $table->unsignedInteger('total_fichiers')->default(0);
            $table->unsignedInteger('total_valides')->default(0);
            $table->unsignedInteger('total_a_verifier')->default(0);
            $table->unsignedInteger('total_rejetes')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots_import');
    }
};
