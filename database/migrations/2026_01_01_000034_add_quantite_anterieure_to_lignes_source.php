<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/** Quantité transportée avant la mise en service de l'application, comptée dans le quota. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_source', function (Blueprint $table) {
            $table->unsignedInteger('quantite_anterieure')->default(0)->after('quantite_autorisee');
        });
        DB::statement("CREATE OR REPLACE VIEW v_solde_importation AS
            SELECT a.id AS autorisation_importation_id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id,
                   l.quantite_autorisee,
                   l.quantite_anterieure + COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS quantite_transportee,
                   CAST(l.quantite_autorisee AS SIGNED) - CAST(l.quantite_anterieure AS SIGNED) - COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS restant
            FROM autorisations_source a
            JOIN lignes_source l ON l.autorisation_importation_id = a.id
            LEFT JOIN lignes_transport lt ON lt.produit_id = l.produit_id
                 AND lt.transport_id IN (SELECT id FROM transports WHERE autorisation_importation_id = a.id)
            LEFT JOIN transports t ON t.id = lt.transport_id AND t.statut IN ('valide','imprime') AND t.deleted_at IS NULL
            WHERE a.deleted_at IS NULL
            GROUP BY a.id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id, l.quantite_autorisee, l.quantite_anterieure");
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_solde_importation');
        Schema::table('lignes_source', fn (Blueprint $table) => $table->dropColumn('quantite_anterieure'));
    }
};
