<?php

namespace Tests\Feature;

use App\Models\{FichierTransportHistorique, Transport, TransportHistorique};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\{Donnees, TestCase};

class ActiviteJourTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private function acteDrive(string $numero, array $attributs = []): TransportHistorique
    {
        $f = FichierTransportHistorique::create(['cle' => uniqid(), 'chemin' => "DRF TRANSPORT/$numero.docx", 'nom_fichier' => "$numero.docx", 'extension' => 'docx', 'taille' => 1, 'statut' => 'lu']);

        return TransportHistorique::create(['fichier_id' => $f->id, 'numero' => $numero, 'statut' => 'retenu', 'valide' => true, 'signature' => sha1($numero), 'categorie' => 'importation',
            'beneficiaire' => 'Établissements EXEMPLE', 'type_transport_id' => $this->type()->id] + $attributs);
    }

    public function test_actes_signes_ou_ajoutes_ce_jour_et_lus_dans_le_drive(): void
    {
        $agent = $this->utilisateur('agent_saisie');
        $s = $this->source();
        $jour = $this->brouillon($s, ['PLANCHE_BB_5M' => 10], $agent);
        $ancien = $this->brouillon($s, ['PLANCHE_BB_5M' => 5], $agent);
        Transport::whereKey($ancien->id)->update(['created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)]);
        $this->acteDrive('DRIVE-DU-JOUR');
        $vieux = $this->acteDrive('DRIVE-ANCIEN', ['date_signature' => '2015-03-02']);
        TransportHistorique::whereKey($vieux->id)->update(['created_at' => now()->subYear()]);

        $page = $this->actingAs($agent)->get(route('jour'))->assertOk();
        $page->assertSee('Activité du jour')->assertSee('Aujourd’hui')
            ->assertSeeInOrder(['id="coupes-du-jour"', 'id="transports-du-jour"'], false)
            ->assertSee(route('transports.show', $jour), false)->assertDontSee(route('transports.show', $ancien), false)
            ->assertSee('DRIVE-DU-JOUR')->assertDontSee('DRIVE-ANCIEN')
            ->assertSee('Aucune autorisation de coupe signée ou ajoutée ce jour.');
        $this->assertSame(1, $page->viewData('chiffres')['saisis']);
        $this->assertSame(1, $page->viewData('chiffres')['drive']);
        $this->assertSame(1, $page->viewData('chiffres')['brouillons']);

        // Un jour passé : l'acte du Drive signé ce jour-là
        $this->get(route('jour', ['date' => '2015-03-02']))->assertOk()->assertSee('DRIVE-ANCIEN')->assertDontSee('DRIVE-DU-JOUR')
            ->assertSee(route('jour'), false);
        // Date future ou invalide : retour à aujourd'hui
        $this->get(route('jour', ['date' => now()->addDays(3)->toDateString()]))->assertOk()->assertSee('DRIVE-DU-JOUR');
        $this->get(route('jour', ['date' => 'n-importe-quoi']))->assertOk()->assertSee('DRIVE-DU-JOUR');
        // Accès depuis la vue d'ensemble
        $this->get(route('tableau-de-bord'))->assertSee(route('jour'), false);
    }

    public function test_reserve_aux_utilisateurs_connectes(): void
    {
        $this->get(route('jour'))->assertRedirect(route('connexion'));
    }
}
