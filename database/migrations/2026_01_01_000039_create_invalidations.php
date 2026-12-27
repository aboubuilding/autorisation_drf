<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statut administratif des documents (second cahier, §5) : chaque invalidation et chaque rétablissement est gardé,
 * avec son motif, sa date et son auteur. Les anciens transports de DRF TRANSPORT reçoivent eux aussi ce statut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invalidations', function (Blueprint $table) {
            $table->id();
            $table->morphs('objet');
            $table->string('action', 20); // invalidation | retablissement
            $table->text('motif')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['objet_type', 'objet_id', 'created_at']);
        });
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->boolean('valide')->default(true)->after('statut')->index();
        });
    }

    public function down(): void
    {
        Schema::table('transports_historiques', fn (Blueprint $t) => $t->dropColumn('valide'));
        Schema::dropIfExists('invalidations');
    }
};
