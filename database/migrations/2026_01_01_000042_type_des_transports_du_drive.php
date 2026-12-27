<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Type d'autorisation de transport des actes lus dans le Drive (DRF TRANSPORT) : déduit du titre de l'acte, à défaut
 * de ses produits (App\Services\TransportsHistoriques\TypeTransportService). Les menus et les listes des
 * autorisations de transport les présentent avec les actes saisis dans l'application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->foreignId('type_transport_id')->nullable()->after('titre')->constrained('types_autorisation')->nullOnDelete();
            $table->index(['type_transport_id', 'statut', 'valide', 'annee'], 'th_type_statut_annee_index');
        });
    }

    public function down(): void
    {
        // La clé étrangère s'appuie sur l'index composé : elle est retirée d'abord
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->dropForeign(['type_transport_id']);
        });
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->dropIndex('th_type_statut_annee_index');
            $table->dropColumn('type_transport_id');
        });
    }
};
