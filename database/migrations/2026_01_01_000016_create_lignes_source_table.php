<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_source', function (Blueprint $table) {
            $table->id();
            $table->foreignId('autorisation_importation_id')->constrained('autorisations_source')->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained('produits')->restrictOnDelete();
            $table->unsignedInteger('quantite_autorisee');
            $table->timestamps();
            $table->unique(['autorisation_importation_id', 'produit_id'], 'lignes_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_source');
    }
};
