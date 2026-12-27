<?php

namespace Tests\Feature;

use App\Models\TypeAutorisation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\{Donnees, TestCase};

class MenusTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_tableau_de_bord_lien_direct_et_menu_importations(): void
    {
        $page = $this->actingAs($this->utilisateur('administrateur'))->get(route('tableau-de-bord'))->assertOk();
        // Tableau de bord : lien direct, sans sous-menu « Vue d'ensemble »
        $page->assertSee('href="'.route('tableau-de-bord').'" class="hnenv-trigger"', false)->assertDontSee('>Vue d’ensemble</a>', false);
        // Menu propre aux importations et à leurs quotas
        $page->assertSeeInOrder(['Importations et quotas', 'Nouvelle autorisation d’importation', 'Toutes les autorisations d’importation',
            'Situation des quotas par importation', 'Importations sous le seuil d’alerte', 'Quittances']);
        $this->get(route('quotas.index'))->assertOk()->assertSee('Suivi des quotas par autorisation d’importation');
    }

    public function test_chaque_type_de_transport_actif_propose_nouveau_document(): void
    {
        $page = $this->actingAs($this->utilisateur('administrateur'))->get(route('tableau-de-bord'))->assertOk();
        $types = TypeAutorisation::where('famille', 'transport')->where('actif', true)->pluck('id');
        $this->assertNotEmpty($types);
        foreach ($types as $id) {
            $page->assertSee(route('transports.create', ['type' => $id]), false);
            $this->get(route('transports.create', ['type' => $id]))->assertOk()->assertSee('Aucune autorisation d’importation ouverte pour ce type de transport');
        }
    }
}
