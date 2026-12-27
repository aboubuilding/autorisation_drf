<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Second cahier : fiche des directions préfectorales (responsable, coordonnées) et rattachement des actes de coupe
 * (§8) ; essences complétées (§9) ; service du signataire (§10). Les coupes déjà enregistrées sont rattachées à la
 * direction préfectorale de leur préfecture lorsqu'elle existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('structures_suivi', function (Blueprint $table) {
            $table->string('responsable')->nullable()->after('prefecture');
            $table->string('telephone', 60)->nullable()->after('responsable');
            $table->string('email')->nullable()->after('telephone');
            $table->string('adresse')->nullable()->after('email');
        });
        Schema::table('autorisations_coupe', function (Blueprint $table) {
            $table->foreignId('direction_id')->nullable()->after('prefecture')->constrained('structures_suivi')->restrictOnDelete();
        });
        Schema::table('essences', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
            $table->string('categorie', 60)->nullable()->after('nom_scientifique');
            $table->string('unite', 20)->nullable()->after('categorie');
            $table->text('description')->nullable()->after('unite');
        });
        Schema::table('signataires', function (Blueprint $table) {
            $table->string('service')->nullable()->after('fonction');
        });

        DB::statement("UPDATE autorisations_coupe c
            JOIN structures_suivi s ON s.nature = 'direction_prefectorale' AND s.prefecture IS NOT NULL AND s.prefecture <> ''
                 AND TRIM(c.prefecture) = TRIM(s.prefecture)
            SET c.direction_id = s.id
            WHERE c.direction_id IS NULL AND c.prefecture IS NOT NULL");
    }

    public function down(): void
    {
        Schema::table('signataires', fn (Blueprint $t) => $t->dropColumn('service'));
        Schema::table('essences', function (Blueprint $t) {
            $t->dropUnique(['code']);
            $t->dropColumn(['code', 'categorie', 'unite', 'description']);
        });
        Schema::table('autorisations_coupe', function (Blueprint $t) {
            $t->dropConstrainedForeignId('direction_id');
        });
        Schema::table('structures_suivi', fn (Blueprint $t) => $t->dropColumn(['responsable', 'telephone', 'email', 'adresse']));
    }
};
