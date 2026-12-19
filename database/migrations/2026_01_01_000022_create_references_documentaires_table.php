<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('references_documentaires', function (Blueprint $table) {
            $table->id();
            $table->string('objet_type', 40);
            $table->unsignedBigInteger('objet_id');
            $table->string('nature', 40);
            $table->string('numero', 120)->nullable();
            $table->date('date_reference')->nullable();
            $table->foreignId('structure_emettrice_id')->nullable()->constrained('structures_suivi')->restrictOnDelete();
            $table->string('avis')->nullable();
            $table->unsignedSmallInteger('ordre')->default(1);
            $table->timestamps();
            $table->index(['objet_type', 'objet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('references_documentaires');
    }
};
