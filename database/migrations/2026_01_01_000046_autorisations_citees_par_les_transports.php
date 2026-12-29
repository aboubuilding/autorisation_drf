<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Autorisations de coupe et d'importation citées par les autorisations de transport du Drive : reconstituées à partir
 * des transports qui les citent (numéro, date, bénéficiaire, quantités), pour suivre leur quota. Quittance citée par
 * chaque transport, sous-dossier du Drive qui donne son type de dossier, et copies rangées par année.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autorisations_citees', function (Blueprint $table) {
            $table->id();
            $table->string('nature', 20)->comment('coupe, importation');
            $table->string('cle', 191)->unique()->comment('nature, numéro normalisé et année : regroupe les transports qui citent la même autorisation');
            $table->string('numero', 80)->nullable();
            $table->date('date_autorisation')->nullable();
            $table->unsignedSmallInteger('annee')->nullable()->index();
            $table->string('beneficiaire', 255)->nullable()->index();
            $table->foreignId('type_transport_id')->nullable()->constrained('types_autorisation')->nullOnDelete();
            $table->foreignId('autorisation_coupe_id')->nullable()->constrained('autorisations_coupe')->nullOnDelete();
            $table->smallInteger('ecart_jours')->nullable()->comment('écart entre la date citée et la date de l’acte de coupe rattaché');
            $table->unsignedInteger('quantite_autorisee')->nullable()->comment('quantité totale citée par les transports');
            $table->unsignedInteger('quantite_transportee')->default(0);
            $table->unsignedInteger('quantite_restante')->nullable()->comment('restant indiqué par le transport le plus récent');
            $table->string('statut_quota', 20)->index()->comment('non_atteint, atteint, depasse, inconnu');
            $table->unsignedInteger('nb_transports')->default(0);
            $table->date('premier_transport')->nullable();
            $table->date('dernier_transport')->nullable();
            $table->json('quittances')->nullable();
            $table->timestamps();
            $table->index(['nature', 'annee']);
        });

        Schema::create('transport_autorisation_citee', function (Blueprint $table) {
            $table->foreignId('transport_historique_id')->constrained('transports_historiques')->cascadeOnDelete();
            $table->foreignId('autorisation_citee_id')->constrained('autorisations_citees')->cascadeOnDelete();
            $table->primary(['transport_historique_id', 'autorisation_citee_id'], 'transport_citee_primary');
            $table->index('autorisation_citee_id');
        });

        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->string('quittance_numero', 80)->nullable()->after('pieces')->index();
            $table->date('quittance_date')->nullable()->after('quittance_numero');
            $table->string('dossier_drive', 191)->nullable()->after('quittance_date')->index()->comment('sous-dossier du Drive : type de dossier');
        });

        Schema::table('fichiers_transport_historique', function (Blueprint $table) {
            $table->json('classements')->nullable()->after('chemin_classe')->comment('copies rangées dans TRANSPORTS/<sous-dossier>/<année>/');
        });
    }

    public function down(): void
    {
        Schema::table('fichiers_transport_historique', fn (Blueprint $t) => $t->dropColumn('classements'));
        Schema::table('transports_historiques', function (Blueprint $t) {
            $t->dropIndex(['quittance_numero']);
            $t->dropIndex(['dossier_drive']);
            $t->dropColumn(['quittance_numero', 'quittance_date', 'dossier_drive']);
        });
        Schema::dropIfExists('transport_autorisation_citee');
        Schema::dropIfExists('autorisations_citees');
    }
};
