<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('structures_document', function (Blueprint $table) {
            $table->id();
            $table->string('objet_type', 40);
            $table->unsignedBigInteger('objet_id');
            $table->foreignId('structure_id')->constrained('structures_suivi')->restrictOnDelete();
            $table->string('role', 10);
            $table->unsignedSmallInteger('ordre')->default(1);
            $table->timestamps();
            $table->index(['objet_type', 'objet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structures_document');
    }
};
