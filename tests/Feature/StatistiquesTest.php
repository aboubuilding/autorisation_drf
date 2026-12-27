<?php

namespace Tests\Feature;

use App\Models\{AutorisationSource, ExecutionConsolidation, Transport};
use App\Services\{ConsolidationService, DossierService, StatistiqueService};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Storage};
use Tests\{Donnees, TestCase};

class StatistiquesTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_tous_les_rapports_et_la_comparaison(): void
    {
        $directeur = $this->utilisateur('directeur');
        $this->valider($this->brouillon($this->source(), ['PLANCHE_BB_5M' => 12]), $directeur);
        $stats = app(StatistiqueService::class);

        foreach (array_keys(StatistiqueService::RAPPORTS) as $code) {
            [$entetes] = $stats->rapport($code, $directeur, ['du' => '2000-01-01', 'au' => '2100-01-01']);
            $this->assertNotEmpty($entetes, $code);
        }
        $t = $stats->tableau($directeur, ['du2' => '2000-01-01', 'au2' => '2000-12-31']);
        $this->assertSame([1, 0, 12], [$t['total'], $t['comparaison']['total'], (int) $t['produits']->first()->quantite]);
    }

    public function test_suivi_par_periode(): void
    {
        $directeur = $this->utilisateur('directeur');
        $this->valider($this->brouillon($this->source(), ['PLANCHE_BB_5M' => 12]), $directeur);
        $suivi = app(\App\Services\SuiviPeriodeService::class);

        foreach (['jour', 'semaine', 'mois', 'annee', 'tout'] as $code) {
            $this->actingAs($directeur)->get(route('tableau-de-bord', ['periode' => $code]))->assertOk()->assertSeeInOrder(['id="synthese-coupe"', 'id="synthese-transport"', 'À surveiller', 'id="titre-coupe"', 'id="titre-transport"'], false)
                ->assertViewHas('parType', fn ($types) => $types->sum('valides') === 1);
            $f = $suivi->periode(['periode' => $code]);
            $operations = $suivi->operations($directeur, $f);
            $this->assertSame(1, $operations->count(), $code);
            $this->assertSame(1, $suivi->activite($operations, $directeur, $f)['saisis'], $code);
            $this->assertSame(1, $suivi->evolution($directeur, $f)['totaux']['transport'], $code);
            $this->actingAs($directeur)->get(route('statistiques.tableau', ['periode' => $code]))->assertOk()->assertSee('Tous les dossiers traités');
        }

        // Période passée : ni activité ni acte validé
        $f = $suivi->periode(['du' => '2000-01-01', 'au' => '2000-12-31']);
        $this->assertSame(['perso', 0, 0], [$f['periode'], $suivi->operations($directeur, $f)->count(), array_sum($suivi->evolution($directeur, $f)['totaux'])]);
        $this->actingAs($directeur)->get(route('statistiques.tableau', ['du' => '2000-01-01', 'au' => '2000-12-31']))->assertOk();
    }

    public function test_consolidation_idempotente_par_uuid(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 30]), $directeur);
        $json = Storage::disk('archive')->get(str_replace('.pdf', '.json', $t->chemin_archive));

        // Simule l'instance centrale : la base ne connaît pas encore ce transport
        $uuid = $t->uuid;
        Transport::query()->forceDelete();
        \App\Models\Quittance::query()->delete();
        AutorisationSource::query()->forceDelete();
        \App\Models\CompteurNumero::query()->delete();

        $dossier = storage_path('framework/testing/consolidation');
        File::deleteDirectory($dossier);
        File::ensureDirectoryExists($dossier);
        File::put("$dossier/a.json", $json);
        File::put("$dossier/b.json", '{invalide');
        $service = app(ConsolidationService::class);
        $premiere = $service->executer($dossier);
        $seconde = $service->executer($dossier);

        $this->assertSame([2, 1, 0, 1], [$premiere->fichiers_lus, $premiere->importes, $premiere->ignores, count($premiere->erreurs)]);
        $this->assertSame([0, 1], [$seconde->importes, $seconde->ignores]);
        $this->assertSame(1, Transport::where('uuid', $uuid)->count());
        $this->assertSame(1, \App\Models\CompteurNumero::value('dernier_numero'));
        $this->assertSame(970, app(\App\Services\QuotaService::class)->situation(AutorisationSource::first())[$this->produit('PLANCHE_BB_5M')]['restant']);
        $this->assertSame(2, ExecutionConsolidation::count());
        File::deleteDirectory($dossier);
    }
}
