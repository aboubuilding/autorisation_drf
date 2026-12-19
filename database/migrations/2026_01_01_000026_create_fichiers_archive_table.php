<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fichiers_archive', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('objet_type', 40);
            $table->unsignedBigInteger('objet_id');
            $table->string('nature', 20);
            $table->string('chemin');
            $table->string('drive_file_id')->nullable();
            $table->char('sha256', 64)->index();
            $table->unsignedBigInteger('taille')->default(0);
            $table->timestamps();
            $table->index(['objet_type', 'objet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fichiers_archive');
    }
};
