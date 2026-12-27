<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Index couvrant pour les statistiques : quantités par famille de produits des actes de transport du Drive
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produits_transport_historique', function (Blueprint $table) {
            $table->index(['transport_historique_id', 'famille', 'quantite'], 'pth_acte_famille_quantite_index');
        });
    }

    public function down(): void
    {
        // MySQL sert la clé étrangère avec cet index : la retirer, supprimer l'index, puis la recréer (avec son propre index)
        Schema::table('produits_transport_historique', function (Blueprint $table) {
            $table->dropForeign(['transport_historique_id']);
        });
        Schema::table('produits_transport_historique', function (Blueprint $table) {
            $table->dropIndex('pth_acte_famille_quantite_index');
            $table->foreign('transport_historique_id')->references('id')->on('transports_historiques')->cascadeOnDelete();
        });
    }
};
