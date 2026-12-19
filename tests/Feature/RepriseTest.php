<?php

namespace Tests\Feature;

use App\Enums\{SourceDonnee, StatutElement};
use App\Models\{AutorisationSource, CompteurNumero, ElementImport, Transport};
use App\Services\Reprise\RepriseService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\{IOFactory, PhpWord};
use Tests\{Donnees, TestCase};

class RepriseTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private function word(array $paragraphes): string
    {
        $doc = new PhpWord;
        $section = $doc->addSection();
        foreach ($paragraphes as $p) {
            $section->addText(htmlspecialchars($p));
        }
        $tmp = tempnam(sys_get_temp_dir(), 'w');
        IOFactory::createWriter($doc, 'Word2007')->save($tmp);
        $contenu = file_get_contents($tmp);
        unlink($tmp);

        return $contenu;
    }

    private function ancien(int $numero, int $quantite, int $jour): string
    {
        $type = $this->type();

        return $this->word([
            (string) $type->champ('titre', $type->libelle),
            'N° '.str_pad($numero, 4, '0', STR_PAD_LEFT).' '.trim($type->suffixe_numero),
            'Autorisation accordée à l’établissement ENTREPRISE FICTIVE ALPHA, suivant autorisation d’importation N° IMP/FICTIVE/77 du 3 janvier 2024 et quittance N° Q-ANC-'.$numero.' du 4 janvier 2024.',
            'Quantité totale : 1000 planches BB 5m',
            "Quantité acquittée : $quantite",
            'Détail : ('.$quantite.') '.\App\Models\Produit::where('code', 'PLANCHE_BB_5M')->value('designation_longue'),
            'Itinéraire : Ville A – Ville B',
            "Lomé, le $jour février 2024",
        ]);
    }

    public function test_inventaire_analyse_validation_doublon_et_annulation(): void
    {
        $disque = Storage::disk('archive');
        $premier = $this->ancien(12, 100, 2);
        $disque->put('ANCIENS/a.docx', $premier);
        $disque->put('ANCIENS/copie.docx', $premier);
        $disque->put('ANCIENS/b.docx', $this->ancien(13, 50, 9));
        $disque->put('ANCIENS/c.pdf', '%PDF');
        $disque->put('ANCIENS/d.docx', 'pas un Word');
        $service = app(RepriseService::class);
        $agent = $this->utilisateur('agent_archives');

        $this->assertSame(['.doc' => 0, '.docx' => 4, 'autres' => 1], $service->compter('ANCIENS'));
        $lot = $service->inventorier('ANCIENS', [], $agent);
        $this->assertSame(4, $lot->total_fichiers); // la copie exacte n'est pas reprise
        $service->analyser($lot);

        $e = ElementImport::where('nom_fichier', 'a.docx')->first();
        $this->assertSame(StatutElement::AVerifier, $e->statut, json_encode($e->toArray()));
        $d = $e->donnees_extraites;
        $this->assertSame([12, '2024-02-02', 'IMP/FICTIVE/77', 'Q-ANC-12'], [$d['numero'], $d['date_signature'], $d['reference'], $d['quittance']], json_encode($d));
        $this->assertSame(100, $d['lignes']['PLANCHE_BB_5M'] ?? null, json_encode($d));
        $this->assertSame(StatutElement::Erreur, ElementImport::where('nom_fichier', 'd.docx')->value('statut'));

        $this->actingAs($agent)->get(route('reprise.element', $e))->assertOk()->assertSee('IMP/FICTIVE/77');
        foreach (ElementImport::where('statut', 'a_verifier')->orderBy('nom_fichier')->get() as $element) {
            $service->valider($element, $agent);
        }
        $this->assertSame(2, Transport::where('source', SourceDonnee::Importe->value)->count());
        $this->assertSame(13, (int) CompteurNumero::where('annee', 2024)->value('dernier_numero'));
        $this->assertSame(850, app(\App\Services\QuotaService::class)->situation(AutorisationSource::first())[$this->produit('PLANCHE_BB_5M')]['restant']);
        $disque->assertExists(['ANCIENS/a.docx', 'TRANSPORT_PLANCHES_CHEVRONS/2024/TRANSPORT_PLANCHES_CHEVRONS-2024-0012.json']);
        $this->assertSame($premier, $disque->get('ANCIENS/a.docx'));
        $this->assertNotEmpty($service->rapport()['lignes']);
        $this->actingAs($agent)->get(route('reprise.rapport'))->assertOk();
        $this->actingAs($agent)->get(route('reprise.show', $lot))->assertOk();

        $service->annuler($lot->refresh());
        $this->assertSame(0, Transport::withTrashed()->count());
        $this->assertSame(0, AutorisationSource::withTrashed()->count());
        $this->assertSame(0, (int) CompteurNumero::where('annee', 2024)->value('dernier_numero'));
        $disque->assertExists('ANCIENS/a.docx');
    }
}
