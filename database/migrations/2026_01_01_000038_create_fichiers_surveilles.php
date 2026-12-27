<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fichiers déjà vus dans le dossier des coupes surveillé : un fichier ajouté ou modifié est repris automatiquement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fichiers_surveilles', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30)->default('coupes');
            $table->string('cle', 40)->unique(); // sha1(chemin|taille|date)
            $table->string('chemin', 1000);
            $table->unsignedBigInteger('taille')->default(0);
            $table->string('sha256', 64)->nullable()->index();
            $table->timestamp('modifie_le')->nullable(); // date du fichier, faute de date de signature
            $table->foreignId('lot_id')->nullable()->constrained('lots_import')->nullOnDelete();
            $table->foreignId('element_id')->nullable()->constrained('elements_import')->nullOnDelete();
            $table->string('chemin_classe', 1000)->nullable(); // copie rangée dans COUPES/<type>/<année>/
            $table->string('resultat', 30); // ajoute, deja_present, illisible
            $table->timestamp('vu_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fichiers_surveilles');
    }
};
