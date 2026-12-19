<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autorisations_source', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('type_transport_id')->constrained('types_autorisation')->restrictOnDelete();
            $table->foreignId('operateur_id')->constrained('operateurs')->restrictOnDelete();
            $table->string('nature_source', 30)->default('importation');
            $table->string('reference', 120)->unique();
            $table->date('date_autorisation');
            $table->string('provenance_localite')->nullable();
            $table->string('provenance_prefecture')->nullable();
            $table->string('provenance_region')->nullable();
            $table->string('provenance_pays')->nullable();
            $table->string('statut', 20)->default('ouverte');
            $table->string('source', 20)->default('application');
            $table->boolean('verifie')->default(true);
            $table->string('poste_id', 40)->nullable();
            $table->text('observations')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['type_transport_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autorisations_source');
    }
};
