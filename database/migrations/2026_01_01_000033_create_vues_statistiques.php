<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // Seuls les transports validés ou imprimés comptent (RG17) ; les importés doivent être vérifiés
        DB::statement("CREATE OR REPLACE VIEW v_solde_importation AS
            SELECT a.id AS autorisation_importation_id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id,
                   l.quantite_autorisee,
                   COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS quantite_transportee,
                   CAST(l.quantite_autorisee AS SIGNED) - COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS restant
            FROM autorisations_source a
            JOIN lignes_source l ON l.autorisation_importation_id = a.id
            LEFT JOIN lignes_transport lt ON lt.produit_id = l.produit_id
                 AND lt.transport_id IN (SELECT id FROM transports WHERE autorisation_importation_id = a.id)
            LEFT JOIN transports t ON t.id = lt.transport_id AND t.statut IN ('valide','imprime') AND t.deleted_at IS NULL
            WHERE a.deleted_at IS NULL
            GROUP BY a.id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id, l.quantite_autorisee");

        DB::statement("CREATE OR REPLACE VIEW v_transports_mensuels AS
            SELECT t.type_transport_id, YEAR(t.date_signature) AS annee, MONTH(t.date_signature) AS mois,
                   lt.produit_id, t.operateur_id, t.source,
                   COUNT(DISTINCT t.id) AS nb_autorisations, SUM(lt.quantite) AS quantite
            FROM transports t
            JOIN lignes_transport lt ON lt.transport_id = t.id AND lt.quantite > 0
            WHERE t.statut IN ('valide','imprime') AND t.deleted_at IS NULL AND (t.source = 'application' OR t.verifie = 1)
            GROUP BY t.type_transport_id, YEAR(t.date_signature), MONTH(t.date_signature), lt.produit_id, t.operateur_id, t.source");

        DB::statement("CREATE OR REPLACE VIEW v_autorisations_mensuelles AS
            SELECT 'transport' AS famille, type_transport_id AS type_autorisation_id, YEAR(date_signature) AS annee,
                   MONTH(date_signature) AS mois, operateur_id AS beneficiaire_id, source, COUNT(*) AS nb_autorisations
            FROM transports
            WHERE statut IN ('valide','imprime') AND deleted_at IS NULL AND (source = 'application' OR verifie = 1)
            GROUP BY type_transport_id, YEAR(date_signature), MONTH(date_signature), operateur_id, source
            UNION ALL
            SELECT 'coupe', type_autorisation_id, YEAR(date_signature), MONTH(date_signature), beneficiaire_id, source, COUNT(*)
            FROM autorisations_coupe
            WHERE statut IN ('valide','imprime') AND deleted_at IS NULL AND (source = 'application' OR verifie = 1)
            GROUP BY type_autorisation_id, YEAR(date_signature), MONTH(date_signature), beneficiaire_id, source");
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_autorisations_mensuelles');
        DB::statement('DROP VIEW IF EXISTS v_transports_mensuels');
        DB::statement('DROP VIEW IF EXISTS v_solde_importation');
    }
};
