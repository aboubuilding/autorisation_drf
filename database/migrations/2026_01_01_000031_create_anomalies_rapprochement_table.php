<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anomalies_rapprochement', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->foreignId('transport_id')->nullable()->constrained('transports')->restrictOnDelete();
            $table->string('chemin', 500)->nullable();
            $table->dateTime('detectee_le');
            $table->dateTime('resolue_le')->nullable();
            $table->foreignId('resolue_par')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('commentaire')->nullable();
            $table->timestamps();
            $table->index(['type', 'resolue_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anomalies_rapprochement');
    }
};
