<?php

namespace Tests\Feature;

use App\Enums\{SourceDonnee, StatutEntrant};
use App\Exceptions\RegleMetier;
use App\Models\{AnomalieRapprochement, DocumentEntrant};
use App\Services\{DepotService, RapprochementService};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\{Donnees, TestCase};

class DocumentsTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_depot_formats_doublons_et_regularisation(): void
    {
        $disque = Storage::disk('archive');
        $disque->put('_A_TRAITER/agent1/scan.pdf', "%PDF-1.4\nfictif");
        $disque->put('_A_TRAITER/agent1/copie.pdf', "%PDF-1.4\nfictif");
        $disque->put('_A_TRAITER/agent1/note.txt', 'texte');
        $depot = app(DepotService::class);
        $this->assertSame(3, $depot->scanner());
        $this->assertSame(0, $depot->scanner());
        $statuts = DocumentEntrant::pluck('statut', 'nom_fichier');
        $this->assertSame([StatutEntrant::Rejete, 'agent1'], [$statuts['note.txt'], DocumentEntrant::first()->deposant]);
        $this->assertEqualsCanonicalizing(['nouveau', 'doublon'], [$statuts['scan.pdf']->value, $statuts['copie.pdf']->value]);
        $disque->assertMissing('_A_TRAITER/agent1/note.txt');

        $source = $this->source();
        $agent = $this->utilisateur('agent_saisie');
        $doc = DocumentEntrant::where('statut', 'nouveau')->first();
        $data = ['autorisation_importation_id' => $source->id, 'numero' => 40, 'date_signature' => '2026-02-01',
            'quittance_numero' => 'QR-1', 'quittance_date' => '2026-01-31', 'quantites' => [$this->produit('PLANCHE_BB_5M') => 25]];
        $t = $depot->regulariser($doc, $data, $agent);

        $this->assertSame([SourceDonnee::Regularise, '0040 BN/DRF/DADRF', 2026], [$t->source, $t->numero_complet, $t->annee]);
        $disque->assertExists(['TRANSPORTS/TRANSPORT_PLANCHES_CHEVRONS/2026/TRANSPORT_PLANCHES_CHEVRONS-2026-0040.pdf',
            'TRANSPORTS/TRANSPORT_PLANCHES_CHEVRONS/2026/TRANSPORT_PLANCHES_CHEVRONS-2026-0040.json']);
        // Le compteur reprend après le numéro saisi
        $this->travelTo('2026-06-01');
        $this->assertSame(41, $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 1]))->numero_seq);

        $disque->put('_A_TRAITER/agent1/autre.pdf', "%PDF-1.4\nautre");
        $depot->scanner();
        $this->expectException(RegleMetier::class);
        $depot->regulariser(DocumentEntrant::where('nom_fichier', 'autre.pdf')->first(),
            ['quittance_numero' => 'QR-2'] + $data, $agent);
    }

    public function test_rapprochement_signale_les_ecarts(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $a = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 1]), $directeur);
        $b = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 1]), $directeur);
        $c = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 1]), $directeur);
        $service = app(RapprochementService::class);
        $this->assertSame(0, $service->executer());

        $disque = Storage::disk('archive');
        $disque->delete($a->chemin_archive);
        $disque->put($c->chemin_archive, 'modifié');
        $disque->put('TRANSPORTS/TRANSPORT_PLANCHES_CHEVRONS/2026/inconnu.json', json_encode(['uuid' => 'x']));
        $b->forceFill(['numero_seq' => null])->saveQuietly();
        $service->executer();

        $types = AnomalieRapprochement::whereNull('resolue_le')->pluck('type')->map->value->unique()->all();
        foreach (['pdf_manquant', 'empreinte_differente', 'json_orphelin', 'trou_numerotation'] as $type) {
            $this->assertContains($type, $types);
        }
        $anomalie = AnomalieRapprochement::where('type', 'pdf_manquant')->where('transport_id', $a->id)->first();
        $service->resoudre($anomalie, 'regenerer_pdf', 'Test', $directeur);
        $disque->assertExists($a->refresh()->chemin_archive);
    }

    public function test_ecrans_du_depot_et_commandes_planifiees(): void
    {
        $agent = $this->utilisateur('agent_saisie');
        $this->source();
        Storage::disk('archive')->put('_A_TRAITER/agent1/scan.pdf', "%PDF-1.4\nfictif");

        $this->actingAs($agent)->get(route('depot.index'))->assertOk()->assertSee('scan.pdf');
        $doc = DocumentEntrant::first();
        $this->actingAs($agent)->get(route('depot.traiter', $doc))->assertOk();
        $this->actingAs($agent)->get(route('depot.apercu', $doc))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['drf:depot', 'drf:archiver', 'drf:rapprocher', 'drf:consolider'] as $commande) {
            $this->artisan($commande)->assertSuccessful();
        }
    }
}
