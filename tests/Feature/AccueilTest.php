<?php

namespace Tests\Feature;

use App\Models\TypeAutorisation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\{Donnees, TestCase};

class AccueilTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_vue_d_ensemble_bandeau_synthese_et_types_sans_acte(): void
    {
        $user = $this->utilisateur('agent_saisie');
        $page = $this->actingAs($user)->get(route('tableau-de-bord', ['periode' => 'jour']))->assertOk();
        // Bandeau d'accueil : salutation et période choisie
        $page->assertSee('Bonjour, '.$user->name)->assertSee('class="periodes periodes-hero"', false);
        // Synthèse des deux familles, puis « À surveiller » et le détail par type
        $page->assertSeeInOrder(['id="synthese-coupe"', 'id="synthese-transport"', 'À surveiller', 'id="titre-coupe"', 'id="titre-transport"'], false);
        $page->assertSee('En attente de décision')->assertSee('Voir tous les actes du Drive');
        // Sans acte sur la période, les types sont regroupés sur une ligne (pas de carte vide)
        $page->assertSee('Aucun acte sur la période')->assertDontSee('class="type-carte', false);
        $type = TypeAutorisation::where('famille', 'transport')->where('actif', true)->first();
        $page->assertSee(route('transports.index', ['type' => $type->id]), false);
        // Le fragment rechargé par le filtre « Type » reste servi
        $this->get(route('tableau-de-bord', ['periode' => 'jour', 'type' => $type->id]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }
}
