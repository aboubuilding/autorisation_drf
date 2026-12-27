<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\{Donnees, TestCase};

class DroitsTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('archive');
    }

    /** Matrice des trois profils : [administrateur, directeur, agent de saisie]. */
    public static function matrice(): array
    {
        return [
            'consulter' => ['consulter', [1, 1, 1]], 'brouillon' => ['brouillon.gerer', [1, 0, 1]], 'supprimer' => ['dossier.supprimer', [1, 0, 0]],
            'décider' => ['dossier.decider', [1, 0, 1]], 'imprimer' => ['dossier.imprimer', [1, 0, 1]],
            'annuler' => ['dossier.annuler', [0, 0, 1]], 'importations' => ['sources.gerer', [1, 0, 1]],
            'dépôt' => ['depot.traiter', [1, 0, 1]], 'reprise' => ['reprise.lancer', [1, 0, 1]],
            'rapprochement lancer' => ['rapprochement.lancer', [1, 0, 1]], 'rapprochement consulter' => ['rapprochement.consulter', [1, 1, 1]],
            'stats tous' => ['stats.tous', [1, 1, 0]], 'opérateurs' => ['operateurs.gerer', [1, 0, 1]],
            'référentiels' => ['referentiels.gerer', [1, 0, 0]], 'utilisateurs' => ['admin.gerer', [1, 0, 0]],
            'audit' => ['audit.consulter', [1, 1, 0]],
            'invalider' => ['document.invalider', [1, 1, 1]], 'numéroter' => ['dossier.numeroter', [1, 0, 1]],
        ];
    }

    #[DataProvider('matrice')]
    public function test_matrice_des_droits(string $capacite, array $attendu): void
    {
        foreach (array_keys(config('droits.roles')) as $i => $role) {
            $this->assertSame((bool) $attendu[$i], $this->utilisateur($role)->can($capacite), "$role / $capacite");
        }
    }

    public function test_le_directeur_consulte_sans_rien_modifier(): void
    {
        $source = $this->source();
        $brouillon = $this->brouillon($source, ['PLANCHE_BB_5M' => 5]);
        $emis = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 5]));
        $this->actingAs($this->utilisateur('directeur'));

        $this->get(route('transports.show', $emis))->assertOk();
        $this->get(route('transports.create'))->assertForbidden();
        $this->post(route('dossiers.etablir', ['transport', $brouillon->id]))->assertForbidden();
        $this->post(route('dossiers.imprimer', ['transport', $emis->id]))->assertForbidden();
        $this->post(route('dossiers.decision', ['transport', $emis->id]).'?valide=0')->assertForbidden();
        $this->post(route('dossiers.numero', ['transport', $emis->id]), ['numero' => 3])->assertForbidden();
        $this->post(route('dossiers.annuler', ['transport', $emis->id]), ['motif' => 'x'])->assertForbidden();
    }

    public function test_l_agent_enregistre_et_valide_en_une_fois(): void
    {
        $t = $this->brouillon($this->source(), ['PLANCHE_BB_5M' => 5]);
        $this->actingAs($this->utilisateur('agent_saisie'))->post(route('dossiers.etablir', ['transport', $t->id]).'?valider=1')->assertOk();

        $this->assertSame([true, 'valide', 0], [$t->refresh()->dossier_valide, $t->statut->value, $t->nb_impressions]);
    }

    public function test_invalidation_motivee_et_retablissement_par_les_trois_profils(): void
    {
        $t = $this->valider($this->brouillon($this->source(), ['PLANCHE_BB_5M' => 5]));
        $cle = ['transport', $t->id];

        // La décision après impression ne s'applique plus à un dossier validé
        $this->actingAs($this->utilisateur('agent_saisie'))->post(route('dossiers.decision', $cle).'?valide=0')->assertForbidden();
        foreach (['agent_saisie', 'directeur', 'administrateur'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->postJson(route('dossiers.invalider', $cle))->assertStatus(422);
            $this->postJson(route('dossiers.invalider', $cle), ['motif' => "Erreur relevée ($role)"])->assertOk();
            $this->assertFalse($t->refresh()->dossier_valide);
            $this->postJson(route('dossiers.invalider', $cle), ['motif' => 'encore'])->assertForbidden();
            $this->postJson(route('dossiers.retablir', $cle))->assertOk();
            $this->assertTrue($t->refresh()->dossier_valide);
        }
        $this->assertSame(['invalidation' => 3, 'retablissement' => 3], \App\Models\Invalidation::where('objet_id', $t->id)->get()->countBy('action')->all());
        $this->get(route('transports.show', $t))->assertOk()->assertSee('Statut administratif')->assertSee('Erreur relevée (directeur)');
    }

    public function test_seul_l_administrateur_supprime_un_dossier_etabli_et_le_stock_revient(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 50]);
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 50]));
        $this->assertSame('soldee', $source->refresh()->statut->value);
        $url = route('dossiers.supprimer', ['transport', $t->id]);

        foreach (['agent_saisie', 'directeur'] as $role) {
            $this->actingAs($this->utilisateur($role))->delete($url, ['motif' => 'x'])->assertForbidden();
        }
        $admin = $this->utilisateur('administrateur');
        $this->actingAs($admin)->deleteJson($url)->assertStatus(422);
        $this->actingAs($admin)->delete($url, ['motif' => 'Saisie en double'])->assertOk();

        $this->assertSoftDeleted($t);
        $this->assertSame('ouverte', $source->refresh()->statut->value);
        $this->assertSame(50, app(\App\Services\QuotaService::class)->situation($source)[$this->produit('PLANCHE_BB_5M')]['restant']);
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('v_transports_mensuels')->sum('quantite'));

        // Le JSON archivé le signale ; la consolidation ne le recrée pas
        $disque = \Illuminate\Support\Facades\Storage::disk('archive');
        $json = json_decode($disque->get(collect($disque->allFiles())->first(fn ($f) => str_ends_with($f, '.json'))), true);
        $this->assertSame('supprime', $json['statut']);
        $this->assertFalse(app(\App\Services\ConsolidationService::class)->importer($json));
        $this->assertSame(0, \App\Models\Transport::count());
    }

    public function test_portee_par_type(): void
    {
        $t = $this->brouillon($this->source(), ['PLANCHE_BB_5M' => 5]);
        $autre = $this->utilisateur('agent_saisie', [$this->type('TRANSPORT_BILLES_TECK')->id]);

        $this->actingAs($autre)->get(route('transports.show', $t))->assertForbidden();
        $this->actingAs($autre)->getJson(route('transports.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSee($t->dossierSource->reference);
        $this->actingAs($this->utilisateur('directeur', []))->get(route('transports.show', $t))->assertOk();
    }

    public function test_toute_route_exige_une_authentification(): void
    {
        $publiques = ['presentation', 'connexion', 'verification', 'storage.local', 'storage.local.upload'];
        foreach (app('router')->getRoutes() as $route) {
            if (in_array($route->getName(), $publiques) || in_array($route->uri(), ['up', 'connexion'])) {
                continue;
            }
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_reponses_ajax_normalisees_et_verrouillage(): void
    {
        $this->actingAs($this->utilisateur('administrateur'))
            ->postJson(route('referentiels.store', 'essences'), [])
            ->assertStatus(422)->assertJsonStructure(['success', 'message', 'errors', 'data'])->assertJson(['success' => false]);
        auth()->logout();

        $u = $this->utilisateur('directeur');
        foreach (range(1, 5) as $i) {
            $this->post('/connexion', ['email' => $u->email, 'password' => 'faux']);
        }
        $this->post('/connexion', ['email' => $u->email, 'password' => 'Test@2026x'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
