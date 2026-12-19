<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('etapes_itineraire', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itineraire_id')->constrained('itineraires')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('localite');
            $table->timestamps();
            $table->unique(['itineraire_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etapes_itineraire');
    }
};
