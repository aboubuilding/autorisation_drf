<?php

namespace Tests\Feature;

use App\Models\{JournalAudit, Parametre};
use App\Services\SauvegardeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\{Donnees, TestCase};

class AdministrationTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_modeles_parametres_et_audit(): void
    {
        $admin = $this->utilisateur('administrateur');
        $type = $this->type();
        $this->actingAs($admin);

        $this->get(route('administration.modeles.essai', $type))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('administration.modeles.televerser', $type), ['fichier' => UploadedFile::fake()->createWithContent('m.html', '<p>${numero_complet}</p>')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonFragment(['success' => true]);
        $this->post(route('administration.modeles.activer', $type), ['version' => 1])->assertSuccessful();
        $this->assertStringEndsWith('v1.html', $type->refresh()->modele_document);
        $this->get(route('administration.modeles'))->assertOk()->assertSee('m.html');

        $valeurs = ['poste_code' => 'POSTE-02', 'mode' => 'poste', 'archive_driver' => 'local', 'inbox_scan_minutes' => 7, 'depot_taille_max_mo' => 15,
            'archive_dossier_classement' => 0, 'archive_docx' => 0, 'validation_chef' => 0, 'validite_jours_defaut' => 7, 'seuil_alerte_quota' => 20,
            'seuil_alerte_mode' => 'pourcentage', 'reprise_seuil_auto' => 101, 'ville' => 'Lomé'];
        $this->postJson(route('administration.parametres.enregistrer'), $valeurs)->assertOk();
        $this->assertSame('20', Parametre::valeur('seuil_alerte_quota'));
        $this->postJson(route('administration.parametres.tester', ['test' => 'ecriture']))->assertOk();
        $this->get(route('administration.audit'))->assertOk()->assertSee('parametres');
        $this->get(route('administration.audit.export'))->assertOk();
        $this->assertGreaterThan(0, JournalAudit::where('action', 'export')->count());

        $this->actingAs($this->utilisateur('agent_saisie'))->get(route('administration.parametres'))->assertForbidden();
    }

    public function test_sauvegarde_de_la_base(): void
    {
        $chemin = app(SauvegardeService::class)->lancer();
        $this->assertStringContainsString('CREATE TABLE', Storage::disk('archive')->get($chemin));
        $this->actingAs($this->utilisateur('administrateur'))->get(route('administration.systeme'))->assertOk()->assertSee(basename($chemin));
        $this->get(route('administration.systeme.telecharger', basename($chemin)))->assertOk();
    }
}
