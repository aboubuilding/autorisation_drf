<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinataires_copie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_transport_id')->constrained('types_autorisation')->restrictOnDelete();
            $table->string('libelle');
            $table->unsignedSmallInteger('ordre')->default(1);
            $table->timestamps();
            $table->index(['type_transport_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinataires_copie');
    }
};
