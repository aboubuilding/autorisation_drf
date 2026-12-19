<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('executions_consolidation', function (Blueprint $table) {
            $table->id();
            $table->string('poste_code', 40)->nullable();
            $table->string('dossier');
            $table->dateTime('debut_le');
            $table->dateTime('fin_le')->nullable();
            $table->unsignedInteger('fichiers_lus')->default(0);
            $table->unsignedInteger('importes')->default(0);
            $table->unsignedInteger('ignores')->default(0);
            $table->json('erreurs')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('executions_consolidation');
    }
};
