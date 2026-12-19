<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produit_type_transport', function (Blueprint $table) {
            $table->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
            $table->foreignId('type_transport_id')->constrained('types_autorisation')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['produit_id', 'type_transport_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produit_type_transport');
    }
};
