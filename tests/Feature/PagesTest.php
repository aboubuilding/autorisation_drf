<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Chaque page GET s'affiche (ou refuse) pour chaque profil, sans erreur serveur. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    // La base doit être semée quel que soit le premier test exécuté
    protected $seed = true;

    protected $seeder = \Database\Seeders\DatabaseSeeder::class;

    public function test_toutes_les_pages_pour_tous_les_profils(): void
    {
        $this->seed(DemoSeeder::class);
        $parametres = [
            'ressource' => \App\Support\Referentiels::RESSOURCES,
            'transport' => [\App\Models\Transport::emis()->value('id'), \App\Models\Transport::where('statut', 'brouillon')->value('id')],
            'coupe' => [\App\Models\AutorisationCoupe::value('id')],
            'source' => [\App\Models\AutorisationSource::value('id')],
            'operateur' => [\App\Models\Operateur::value('id')],
        ];
        $echecs = [];
        foreach (User::with('roles')->get() as $user) {
            $vues = 0;
            foreach (Route::getRoutes() as $route) {
                if (! in_array('GET', $route->methods()) || ! in_array('auth', $route->gatherMiddleware())) {
                    continue;
                }
                $urls = [$route->uri()];
                foreach ($route->parameterNames() as $nom) {
                    if (! isset($parametres[$nom])) {
                        continue 2;
                    }
                    $urls = collect($urls)->crossJoin($parametres[$nom])->map(fn ($c) => str_replace('{'.$nom.'}', $c[1], $c[0]))->all();
                }
                foreach ($urls as $url) {
                    $this->app['auth']->forgetGuards();
                    $reponse = $this->actingAs($user->fresh())->get($url);
                    $code = $reponse->baseResponse->getStatusCode();
                    if (! in_array($code, [200, 302, 403, 404])) {
                        $echecs[] = "{$user->roleCode()} $url : $code ".($reponse->exception?->getMessage());
                    }
                    $vues += $code === 200;
                }
            }
            $this->assertGreaterThan(5, $vues, $user->roleCode());
        }
        $this->assertSame([], array_slice($echecs, 0, 12));
    }

    public function test_un_menu_par_type_avec_saisie_preselectionnee(): void
    {
        $this->seed(DemoSeeder::class);
        $agent = \App\Models\User::where('email', 'agent.saisie@drf.test')->first();
        $type = \App\Models\TypeAutorisation::where('code', 'TRANSPORT_BILLES_TECK')->first();
        $agent->types()->sync(\App\Models\TypeAutorisation::pluck('id'));
        $url = route('transports.create', ['type' => $type->id]);

        $this->actingAs($agent->fresh())->get('/')->assertOk()->assertSee('Billes de teck')->assertSee($url, false);
        $this->get($url)->assertOk()->assertSeeInOrder(['value="'.$type->id.'" selected', $type->libelle], false);
    }
}
