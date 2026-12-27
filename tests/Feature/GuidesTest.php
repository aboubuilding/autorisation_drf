<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\{Donnees, TestCase};

class GuidesTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_chaque_profil_telecharge_son_guide_pdf(): void
    {
        foreach (['agent_saisie' => 'GUIDE_AGENT.pdf', 'directeur' => 'GUIDE_DIRECTEUR.pdf', 'administrateur' => 'GUIDE_ADMINISTRATEUR.pdf'] as $role => $fichier) {
            $user = $this->utilisateur($role);
            // Lien dans le menu de l'utilisateur
            $this->actingAs($user)->get(route('compte'))->assertOk()->assertSee(route('guide', $role), false);
            $reponse = $this->get(route('guide'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringContainsString($fichier, $reponse->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF', file_get_contents($reponse->getFile()->getPathname()));
        }
    }

    public function test_un_profil_ne_telecharge_pas_le_guide_d_un_autre(): void
    {
        $this->actingAs($this->utilisateur('agent_saisie'))->get(route('guide', 'administrateur'))->assertForbidden();
        $this->actingAs($this->utilisateur('directeur'))->get(route('guide', 'agent_saisie'))->assertForbidden();
        // L'administrateur dispose des trois guides
        $admin = $this->utilisateur('administrateur');
        $this->actingAs($admin)->get(route('compte'))->assertSee('Guide du directeur (PDF)')->assertSee('Guide de l’agent de saisie (PDF)');
        $this->get(route('guide', 'directeur'))->assertOk();
        // Profil inconnu : aucune route ; sans connexion : page de connexion
        $this->get('/guide/inconnu')->assertNotFound();
        auth()->logout();
        $this->get(route('guide'))->assertRedirect(route('connexion'));
    }
}
