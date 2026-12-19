<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_transport', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_id')->constrained('transports')->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained('produits')->restrictOnDelete();
            $table->unsignedInteger('quantite')->default(0);
            $table->unsignedInteger('total_autorise')->nullable();
            $table->unsignedInteger('deja_transporte')->nullable();
            $table->unsignedInteger('restant')->nullable();
            $table->timestamps();
            $table->unique(['transport_id', 'produit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_transport');
    }
};
