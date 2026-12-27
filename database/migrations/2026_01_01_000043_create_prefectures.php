<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Référentiel des préfectures (paramétrable par l'administrateur) : région et direction préfectorale liée.
 * Les actes de coupe et les actes de transport lus dans le Drive y sont rattachés (prefecture_id) pour le reporting
 * par préfecture ; les transports saisis le sont par leur direction préfectorale (prefecture_suivi_id).
 * La liste initiale est celle de config/drf.php (prefectures).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prefectures', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 80)->unique();
            $table->string('region', 60)->nullable();
            $table->foreignId('direction_id')->nullable()->constrained('structures_suivi')->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
        Schema::table('autorisations_coupe', function (Blueprint $table) {
            $table->foreignId('prefecture_id')->nullable()->after('prefecture')->constrained('prefectures')->nullOnDelete();
        });
        Schema::table('transports_historiques', function (Blueprint $table) {
            $table->foreignId('prefecture_id')->nullable()->after('prefecture')->constrained('prefectures')->nullOnDelete();
        });

        $maintenant = now();
        foreach (config('drf.prefectures', []) as $nom => $region) {
            DB::table('prefectures')->insert(['nom' => $nom, 'region' => $region, 'actif' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        }
        // Direction préfectorale existante de chaque préfecture (même nom de préfecture)
        foreach (DB::table('structures_suivi')->where('nature', 'direction_prefectorale')->whereNotNull('prefecture')->get(['id', 'prefecture']) as $d) {
            DB::table('prefectures')->where('nom', $d->prefecture)->whereNull('direction_id')->update(['direction_id' => $d->id]);
        }
    }

    public function down(): void
    {
        Schema::table('transports_historiques', fn (Blueprint $table) => $table->dropConstrainedForeignId('prefecture_id'));
        Schema::table('autorisations_coupe', fn (Blueprint $table) => $table->dropConstrainedForeignId('prefecture_id'));
        Schema::dropIfExists('prefectures');
    }
};
