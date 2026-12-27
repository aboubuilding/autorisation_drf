<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Plus de circuit de validation : l’agent établit et imprime, puis indique si le dossier a été validé.
 * dossier_valide : null = pas encore décidé, 1 = validé (compté), 0 = non validé (non compté).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['transports', 'autorisations_coupe'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('dossier_valide')->nullable()->after('statut')->index());
            DB::table($table)->where('statut', 'a_verifier')->update(['statut' => 'brouillon', 'verifie' => false]);
            // Les dossiers déjà émis et comptés le restent
            DB::table($table)->whereIn('statut', ['valide', 'imprime'])
                ->where(fn ($q) => $q->where('source', 'application')->orWhere('verifie', true))
                ->update(['dossier_valide' => true]);
        }
        Schema::table('lots_import', fn (Blueprint $t) => $t->boolean('dossier_valide')->nullable());

        DB::statement("CREATE OR REPLACE VIEW v_solde_importation AS
            SELECT a.id AS autorisation_importation_id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id,
                   l.quantite_autorisee,
                   l.quantite_anterieure + COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS quantite_transportee,
                   CAST(l.quantite_autorisee AS SIGNED) - CAST(l.quantite_anterieure AS SIGNED) - COALESCE(SUM(CASE WHEN t.id IS NOT NULL THEN lt.quantite ELSE 0 END), 0) AS restant
            FROM autorisations_source a
            JOIN lignes_source l ON l.autorisation_importation_id = a.id
            LEFT JOIN lignes_transport lt ON lt.produit_id = l.produit_id
                 AND lt.transport_id IN (SELECT id FROM transports WHERE autorisation_importation_id = a.id)
            LEFT JOIN transports t ON t.id = lt.transport_id AND t.statut IN ('valide','imprime') AND t.deleted_at IS NULL AND (t.dossier_valide IS NULL OR t.dossier_valide = 1)
            WHERE a.deleted_at IS NULL
            GROUP BY a.id, a.type_transport_id, a.operateur_id, a.statut, l.produit_id, l.quantite_autorisee, l.quantite_anterieure");

        DB::statement("CREATE OR REPLACE VIEW v_transports_mensuels AS
            SELECT t.type_transport_id, YEAR(t.date_signature) AS annee, MONTH(t.date_signature) AS mois,
                   lt.produit_id, t.operateur_id, t.source,
                   COUNT(DISTINCT t.id) AS nb_autorisations, SUM(lt.quantite) AS quantite
            FROM transports t
            JOIN lignes_transport lt ON lt.transport_id = t.id AND lt.quantite > 0
            WHERE t.statut IN ('valide','imprime') AND t.deleted_at IS NULL AND t.dossier_valide = 1
            GROUP BY t.type_transport_id, YEAR(t.date_signature), MONTH(t.date_signature), lt.produit_id, t.operateur_id, t.source");

        DB::statement("CREATE OR REPLACE VIEW v_autorisations_mensuelles AS
            SELECT 'transport' AS famille, type_transport_id AS type_autorisation_id, YEAR(date_signature) AS annee,
                   MONTH(date_signature) AS mois, operateur_id AS beneficiaire_id, source, COUNT(*) AS nb_autorisations
            FROM transports
            WHERE statut IN ('valide','imprime') AND deleted_at IS NULL AND dossier_valide = 1
            GROUP BY type_transport_id, YEAR(date_signature), MONTH(date_signature), operateur_id, source
            UNION ALL
            SELECT 'coupe', type_autorisation_id, YEAR(date_signature), MONTH(date_signature), beneficiaire_id, source, COUNT(*)
            FROM autorisations_coupe
            WHERE statut IN ('valide','imprime') AND deleted_at IS NULL AND dossier_valide = 1
            GROUP BY type_autorisation_id, YEAR(date_signature), MONTH(date_signature), beneficiaire_id, source");
    }

    public function down(): void
    {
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

        Schema::table('lots_import', fn (Blueprint $t) => $t->dropColumn('dossier_valide'));
        foreach (['transports', 'autorisations_coupe'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['dossier_valide']);
                $t->dropColumn('dossier_valide');
            });
        }
    }
};
