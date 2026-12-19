<?php

namespace Tests\Feature;

use App\Models\Parametre;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\{Donnees, TestCase};

class DroitsTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    /** Matrice du document : [administrateur, directeur, chef, agent saisie, agent archives, consultant]. */
    public static function matrice(): array
    {
        return [
            'consulter' => ['consulter', [1, 1, 1, 1, 1, 1]], 'brouillon' => ['brouillon.gerer', [0, 0, 1, 1, 0, 0]],
            'vérifier' => ['dossier.verifier', [0, 1, 1, 0, 0, 0]], 'imprimer' => ['dossier.imprimer', [0, 1, 1, 1, 0, 0]],
            'annuler' => ['dossier.annuler', [0, 1, 0, 0, 0, 0]], 'importations' => ['sources.gerer', [0, 1, 1, 1, 0, 0]],
            'dépôt' => ['depot.traiter', [0, 0, 1, 1, 1, 0]], 'reprise' => ['reprise.lancer', [1, 0, 0, 0, 1, 0]],
            'rapprochement lancer' => ['rapprochement.lancer', [1, 0, 0, 0, 1, 0]], 'rapprochement consulter' => ['rapprochement.consulter', [1, 1, 0, 0, 1, 0]],
            'stats tous' => ['stats.tous', [1, 1, 0, 0, 0, 0]], 'opérateurs' => ['operateurs.gerer', [1, 0, 1, 1, 0, 0]],
            'référentiels' => ['referentiels.gerer', [1, 0, 0, 0, 0, 0]], 'utilisateurs' => ['admin.gerer', [1, 0, 0, 0, 0, 0]],
            'audit' => ['audit.consulter', [1, 1, 0, 0, 0, 0]],
        ];
    }

    #[DataProvider('matrice')]
    public function test_matrice_des_droits(string $capacite, array $attendu): void
    {
        foreach (array_keys(config('droits.roles')) as $i => $role) {
            $this->assertSame((bool) $attendu[$i], $this->utilisateur($role)->can($capacite), "$role / $capacite");
        }
    }

    public function test_validation_par_le_chef_parametrable(): void
    {
        $t = $this->brouillon($this->source(), ['PLANCHE_BB_5M' => 5]);
        $t->update(['statut' => 'a_verifier', 'verifie' => true]);
        $chef = $this->utilisateur('chef_division');

        $this->assertFalse($chef->can('valider', $t->load('type')));
        Parametre::definir('validation_chef', '1', 'validation');
        $this->assertTrue($chef->can('valider', $t));
        $this->assertFalse($this->utilisateur('agent_saisie')->can('valider', $t));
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
        $publiques = ['connexion', 'verification', 'storage.local', 'storage.local.upload'];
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

        $u = $this->utilisateur('consultant');
        foreach (range(1, 5) as $i) {
            $this->post('/connexion', ['email' => $u->email, 'password' => 'faux']);
        }
        $this->post('/connexion', ['email' => $u->email, 'password' => 'Test@2026x'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
