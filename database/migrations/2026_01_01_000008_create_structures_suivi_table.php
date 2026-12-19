<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('structures_suivi', function (Blueprint $table) {
            $table->id();
            $table->string('nature', 30)->index();
            $table->string('code_court', 30)->nullable();
            $table->string('intitule');
            $table->string('region')->nullable();
            $table->string('prefecture')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structures_suivi');
    }
};
