<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Index des colonnes filtrées, jointes ou triées par les listes, le tableau de bord et les statistiques.
 * Les actes de transport du Drive (plus de 60 000) sont presque toujours lus avec « statut = retenu et valide »,
 * puis filtrés ou triés par date de l'acte, bénéficiaire ou date d'ajout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->index(['statut', 'valide', 'created_at'], 'th_statut_valide_ajout_index');        // « Ajoutées récemment », derniers actes
            $table->index(['statut', 'valide', 'beneficiaire'], 'th_statut_valide_beneficiaire_index'); // filtre et classement par opérateur
        });
        // Date de l'acte = date de signature, à défaut date de la pièce la plus récente : index sur l'expression même
        // qu'emploient les filtres de période et le tri des listes (MySQL 8)
        DB::statement('CREATE INDEX th_statut_valide_date_index ON transports_historiques (statut, valide, (COALESCE(date_signature, date_reference)))');

        foreach (['transports', 'autorisations_coupe'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->index(['statut', 'dossier_valide', 'date_signature'], $table.'_valides_date_index'); // actes validés sur une période
                $t->index('created_at', $table.'_ajout_index');                                          // derniers ajoutés
            });
        }

        Schema::table('elements_import', function (Blueprint $table) {
            $table->index('statut', 'elements_import_statut_index'); // files de la reprise (à analyser, à vérifier)
        });
    }

    public function down(): void
    {
        Schema::table('elements_import', fn (Blueprint $t) => $t->dropIndex('elements_import_statut_index'));
        foreach (['transports', 'autorisations_coupe'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex($table.'_valides_date_index');
                $t->dropIndex($table.'_ajout_index');
            });
        }
        DB::statement('DROP INDEX th_statut_valide_date_index ON transports_historiques');
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->dropIndex('th_statut_valide_ajout_index');
            $table->dropIndex('th_statut_valide_beneficiaire_index');
        });
    }
};
