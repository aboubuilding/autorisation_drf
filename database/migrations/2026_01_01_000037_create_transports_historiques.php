<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des anciennes autorisations de transport lues dans le dossier « DRF TRANSPORT » du Drive.
 * Les originaux ne sont jamais modifiés : un fichier est lu une fois, ses copies y sont rattachées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fichiers_transport_historique', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 191)->unique()->comment('nom, taille et date du fichier : regroupe les copies');
            $table->char('sha256', 64)->nullable()->index();
            $table->string('chemin', 1000)->comment('premier exemplaire trouvé, relatif à la racine');
            $table->string('nom_fichier', 255);
            $table->string('extension', 10);
            $table->unsignedInteger('taille');
            $table->unsignedSmallInteger('nb_copies')->default(1);
            $table->string('statut', 20)->index()->comment('a_lire, lu, sans_transport, illisible, non_lu');
            $table->string('message', 500)->nullable();
            $table->date('date_creation')->nullable();
            $table->date('date_modification')->nullable();
            $table->unsignedSmallInteger('nb_actes')->default(0);
            $table->string('chemin_classe', 1000)->nullable()->comment('copie rangée par année dans le dossier Autorisations');
            $table->timestamp('lu_le')->nullable();
            $table->timestamps();
        });

        Schema::create('chemins_transport_historique', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fichier_id')->constrained('fichiers_transport_historique')->cascadeOnDelete();
            $table->string('chemin', 1000);
            $table->char('empreinte_chemin', 40)->unique();
            $table->timestamps();
        });

        Schema::create('transports_historiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fichier_id')->constrained('fichiers_transport_historique')->cascadeOnDelete();
            $table->unsignedSmallInteger('rang')->default(1)->comment('position de l’acte dans le fichier');
            $table->string('statut', 20)->index()->comment('retenu, doublon, incomplet');
            $table->foreignId('doublon_de')->nullable()->constrained('transports_historiques')->nullOnDelete();
            $table->char('signature', 40)->index();
            $table->string('titre', 255)->nullable();
            $table->string('numero', 60)->nullable();
            $table->string('serie', 60)->nullable()->comment('suffixe du numéro : T/DRF/DF, BN/DRF/DF, /DEF…');
            $table->date('date_signature')->nullable();
            $table->unsignedSmallInteger('annee')->nullable()->index();
            $table->date('date_reference')->nullable();
            $table->string('annee_source', 20)->nullable()->comment('signature, piece, fichier, dossier');
            $table->string('categorie', 30)->index();
            $table->string('beneficiaire', 255)->nullable()->index();
            $table->string('civilite', 40)->nullable();
            $table->string('qualite', 255)->nullable();
            $table->string('localite', 150)->nullable();
            $table->string('prefecture', 100)->nullable()->index();
            $table->string('region', 100)->nullable()->index();
            $table->string('itineraire', 500)->nullable();
            $table->string('regime', 20)->nullable()->comment('exonere, peage, taxes');
            $table->unsignedInteger('quantite_totale')->nullable();
            $table->unsignedInteger('quantite_deja')->nullable();
            $table->unsignedInteger('quantite_transportee')->nullable();
            $table->unsignedInteger('quantite_restante')->nullable();
            $table->unsignedInteger('nb_produits')->default(0)->comment('somme des quantités du libellé');
            $table->decimal('volume_m3', 12, 3)->nullable();
            $table->boolean('teck')->default(false);
            $table->json('produits')->nullable();
            $table->json('pieces')->nullable();
            $table->text('objet')->nullable()->comment('paragraphe qui accorde l’autorisation');
            $table->json('anomalies')->nullable();
            $table->timestamps();
            $table->unique(['fichier_id', 'rang']);
        });

        Schema::create('produits_transport_historique', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_historique_id')->constrained('transports_historiques')->cascadeOnDelete();
            $table->string('libelle', 255);
            $table->string('famille', 40)->index();
            $table->decimal('quantite', 14, 3)->comment('unités, ou m³ pour un volume');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produits_transport_historique');
        Schema::dropIfExists('transports_historiques');
        Schema::dropIfExists('chemins_transport_historique');
        Schema::dropIfExists('fichiers_transport_historique');
    }
};
