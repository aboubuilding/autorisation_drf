<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_essences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('autorisation_coupe_id')->constrained('autorisations_coupe')->cascadeOnDelete();
            $table->foreignId('essence_id')->constrained('essences')->restrictOnDelete();
            $table->unsignedInteger('nb_pieds')->nullable();
            $table->decimal('volume_m3', 12, 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_essences');
    }
};
