<?php

namespace Tests\Feature;

use App\Models\{AutorisationCoupe, Operateur};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\{Donnees, TestCase};

/** Recherche globale et navigation par année. Données fictives. */
class RechercheTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_recherche_globale_et_navigation_par_annee(): void
    {
        Storage::fake('archive');
        $t = $this->valider($this->brouillon($this->source(), ['PLANCHE_BB_5M' => 5]));
        $type = $this->type('COUPE_ECLAIRCIE');
        $o = Operateur::create(['raison_sociale' => 'EXEMPLE Fictif Amévi']);
        foreach ([2019, 2021] as $an) {
            AutorisationCoupe::create(['type_autorisation_id' => $type->id, 'beneficiaire_id' => $o->id, 'statut' => 'valide', 'source' => 'importe',
                'annee' => $an, 'date_signature' => "$an-03-04", 'dossier_valide' => $an === 2019, 'prefecture' => 'Préfecture Fictive', 'created_by' => 1]);
        }
        $agent = $this->utilisateur('agent_saisie');

        $this->actingAs($agent)->get(route('recherche', ['q' => 'Amévi']))->assertOk()
            ->assertSee('Autorisations de coupe et de dégagement — 2 résultats')->assertSee('EXEMPLE Fictif Amévi');
        $this->actingAs($agent)->get(route('recherche', ['q' => 'Amévi', 'statut' => 'invalide']))->assertOk()->assertSee('— 1 résultat');
        $this->actingAs($agent)->get(route('recherche', ['q' => $t->numero_complet, 'famille' => 'transport']))->assertOk()->assertSee('Autorisations de transport — 1 résultat');
        $this->actingAs($agent)->get(route('recherche', ['prefecture' => 'Fictive', 'annee' => 2021]))->assertOk()->assertSee('coupe et de dégagement — 1 résultat');
        // Navigation par année sur la liste du type
        $this->actingAs($agent)->get(route('coupes.index', ['type' => $type->id]))->assertOk()->assertSee('Documents par année', false)->assertSee('2021');
        $this->actingAs($this->utilisateur('directeur'))->get(route('recherche', ['q' => 'Amévi']))->assertOk();
    }
}
