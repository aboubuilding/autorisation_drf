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

    public function test_ancien_document_sans_numero_repris_sans_numero_puis_numerote(): void
    {
        $type = $this->type('COUPE_ECLAIRCIE');
        Storage::disk('archive')->put('ANCIENS/vierge.docx', $this->word([(string) $type->champ('titre', $type->libelle),
            'N°__________'.$type->suffixe_numero,
            'Une autorisation de coupe d’éclaircie sélective de (10) pieds de teck, est accordée à Monsieur EXEMPLE Kossi.']));
        $service = app(RepriseService::class);
        $agent = $this->utilisateur('agent_saisie');
        $service->inventorier('ANCIENS', [], $agent);
        $e = ElementImport::first();

        // Aucun numéro n'est proposé ; seule la date l'est (date du fichier)
        $this->actingAs($agent)->get(route('reprise.element', $e))->assertOk()
            ->assertSee('Aucun numéro dans le document')->assertViewHas('d', fn ($d) => $d['numero'] === null && $d['date_signature'] === today()->toDateString());
        $p = $service->proposition($e->refresh(), $e->donnees_extraites);
        $this->assertSame([null, today()->toDateString()], [$p['numero'], $p['date_signature']]);
        // Une date de fichier antérieure aux références est écartée
        $p = $service->proposition($e, ['references' => [['date_reference' => today()->addDay()->toDateString()]]] + $e->donnees_extraites);
        $this->assertSame(today()->toDateString(), $p['date_signature']);

        // Validé sans numéro : enregistré, compté, rangé sous un nom « SN » ; le compteur n'avance pas
        $service->preparer($e);
        $service->corriger($e->refresh(), ['type_id' => $type->id, 'date_signature' => today()->toDateString(), 'operateur' => 'EXEMPLE Kossi', 'dossier_valide' => true]);
        $service->valider($e->refresh(), $agent);
        $acte = \App\Models\AutorisationCoupe::findOrFail($e->refresh()->donnees_extraites['crees']['coupe_id']);
        $this->assertSame([null, null, 'Sans numéro', true], [$acte->numero_seq, $acte->numero_complet, $acte->libelle_numero, $acte->dossier_valide]);
        $this->assertMatchesRegularExpression('#/COUPE_ECLAIRCIE-\d{4}-SN\d{6}\.docx$#', $acte->chemin_archive);
        Storage::disk('archive')->assertExists($acte->chemin_archive);
        $this->assertSame(0, (int) CompteurNumero::max('dernier_numero'));
        // Aperçu dans la fiche du document d'origine, servi isolé (aucun script)
        $this->actingAs($this->utilisateur('directeur'))->get(route('coupes.show', $acte))->assertOk()->assertSee(route('dossiers.apercu', ['coupe', $acte->id]), false);
        $apercu = $this->actingAs($this->utilisateur('directeur'))->get(route('dossiers.apercu', ['coupe', $acte->id]))->assertOk();
        $this->assertStringContainsString('sandbox', $apercu->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('<script', $apercu->getContent());

        // Le numéro porté sur l'acte signé est renseigné plus tard : fichiers renommés, compteur avancé, trace
        $this->actingAs($agent)->postJson(route('dossiers.numero', ['coupe', $acte->id]), ['numero' => 7])->assertOk();
        $acte->refresh();
        $this->assertSame(7, $acte->numero_seq);
        $this->assertMatchesRegularExpression('#/COUPE_ECLAIRCIE-\d{4}-0*7\.docx$#', $acte->chemin_archive);
        Storage::disk('archive')->assertExists($acte->chemin_archive);
        Storage::disk('archive')->assertExists(preg_replace('/\.docx$/', '.json', $acte->chemin_archive));
        $this->assertSame(7, (int) CompteurNumero::where('annee', $acte->annee)->max('dernier_numero'));
        $this->assertTrue(\App\Models\JournalAudit::where('action', 'numero')->exists());
        // Le directeur (consultation) ne peut pas numéroter
        $this->actingAs($this->utilisateur('directeur'))->postJson(route('dossiers.numero', ['coupe', $acte->id]), ['numero' => 8])->assertForbidden();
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
        $agent = $this->utilisateur('agent_saisie');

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
        foreach (ElementImport::with('lot')->where('statut', 'a_verifier')->orderBy('nom_fichier')->get() as $element) {
            $service->valider($element, $agent);
        }
        $this->assertSame(2, Transport::where('source', SourceDonnee::Importe->value)->count());
        $this->assertSame(13, (int) CompteurNumero::where('annee', 2024)->value('dernier_numero'));
        $this->assertSame(850, app(\App\Services\QuotaService::class)->situation(AutorisationSource::first())[$this->produit('PLANCHE_BB_5M')]['restant']);
        $disque->assertExists(['ANCIENS/a.docx', 'TRANSPORTS/TRANSPORT_PLANCHES_CHEVRONS/2024/TRANSPORT_PLANCHES_CHEVRONS-2024-0012.json']);
        $this->assertSame($premier, $disque->get('ANCIENS/a.docx'));
        $this->assertNotEmpty($service->rapport()['lignes']);
        $this->actingAs($agent)->get(route('reprise.rapport'))->assertOk();
        // L'agent de saisie voit tous les documents du Drive, repris ou non
        $saisie = $this->utilisateur('agent_saisie');
        $disque->put('ANCIENS/nouveau.docx', 'x');
        $this->actingAs($saisie)->get(route('actes-drive.index'))->assertOk()->assertSee('a.docx')->assertSee('nouveau.docx')
            ->assertViewHas('total', 6)->assertDontSee('_HISTORIQUE_ORIGINAUX');
        $this->actingAs($saisie)->get(route('actes-drive.fichier', ['chemin' => 'ANCIENS/a.docx']))->assertOk();
        $this->actingAs($saisie)->get(route('actes-drive.fichier', ['chemin' => '../.env']))->assertNotFound();
        // Le directeur aussi, sans pouvoir reprendre
        $this->actingAs($this->utilisateur('directeur'))->get(route('actes-drive.index'))->assertOk()->assertSee('nouveau.docx')->assertDontSee('Reprendre</a>', false);
        $disque->delete('ANCIENS/nouveau.docx');
        $repris = Transport::first();
        $this->actingAs($agent)->get(route('dossiers.pdf', ['transport', $repris->id]))->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->actingAs($agent)->get(route('transports.show', $repris))->assertOk()->assertSee('Télécharger le document d’origine');
        $this->actingAs($agent)->get(route('reprise.show', $lot))->assertOk();

        $service->annuler($lot->refresh());
        $this->assertSame(0, Transport::withTrashed()->count());
        $this->assertSame(0, AutorisationSource::withTrashed()->count());
        $this->assertSame(0, (int) CompteurNumero::where('annee', 2024)->value('dernier_numero'));
        $disque->assertExists('ANCIENS/a.docx');
    }

    public function test_type_reconnu_d_apres_le_titre(): void
    {
        $extracteur = app(\App\Services\Reprise\ExtracteurService::class);
        $type = function (string $texte) use ($extracteur) {
            $id = $extracteur->extraire(['texte' => $texte, 'paragraphes' => explode("\n", $texte), 'surlignes' => []])['type_id'];

            return \App\Models\TypeAutorisation::find($id)?->code;
        };
        // Texte fictif dont le corps évoque l'éclaircie mais dont le titre est un renouvellement de dégagement
        $this->assertSame('RENOUVELLEMENT_DEGAGEMENT', $type("REPUBLIQUE TOGOLAISE\nRENOUVELLEMENT D’AUTORISATION DE DEGAGEMENT\nVu l’autorisation de coupe d’éclaircie sélective N°01 ;\nUne autorisation est accordée à Monsieur EXEMPLE Fictif."));
        $this->assertSame('COUPE_ECLAIRCIE', $type("AUTORISATION DE COUPE D’ECLAIRCIE SELECTIVE\nUne autorisation est accordée à Monsieur EXEMPLE Fictif."));
    }

    public function test_numero_et_date_laisses_en_blanc_ne_sont_pas_inventes(): void
    {
        $texte = "N°__________/MERFPCCC/CAB/SG/DRF\nAUTORISATION DE COUPE D’ECLAIRCIE SELECTIVE\nVu le décret N°2021-083/PR du 11 août 2021 ;\nVu l’autorisation N°12/MERFPCCC/CAB/SG/DRF ;\nLOME, LE ________";
        $d = app(\App\Services\Reprise\ExtracteurService::class)->extraire(['texte' => $texte, 'paragraphes' => explode("\n", $texte), 'surlignes' => []]);

        $this->assertSame([null, null], [$d['numero'], $d['date_signature']]);
        Storage::disk('archive')->put('ANCIENS/a.docm', $this->word(['essai']));
        Storage::disk('archive')->put('ANCIENS/~$a.docx', 'verrou');
        Storage::disk('archive')->put('ANCIENS/x.tmp', 'temporaire');
        $this->assertSame(['.doc' => 0, '.docx' => 1, 'autres' => 0], app(RepriseService::class)->compter('ANCIENS'));
    }

    public function test_choix_valide_ou_non_pour_un_document_ou_pour_tout_le_lot(): void
    {
        Storage::disk('archive')->put('ANCIENS/a.docx', $this->ancien(12, 100, 2));
        Storage::disk('archive')->put('ANCIENS/b.docx', $this->ancien(13, 50, 9));
        $service = app(RepriseService::class);
        $agent = $this->utilisateur('agent_saisie');
        $lot = $service->inventorier('ANCIENS', [], $agent);
        $service->analyser($lot);
        $compte = fn () => (int) \Illuminate\Support\Facades\DB::table('v_transports_mensuels')->sum('quantite');

        // Un document déjà repris sans décision n'est pas compté
        $service->valider(ElementImport::where('nom_fichier', 'a.docx')->first(), $agent);
        $this->assertSame(0, $compte());

        // Le choix pour le lot vaut pour le document déjà repris et pour celui qui reste
        $this->actingAs($agent)->post(route('reprise.decision', $lot).'?valide=1')->assertOk();
        $this->assertSame(100, $compte());
        $service->valider(ElementImport::where('nom_fichier', 'b.docx')->first(), $agent);
        $this->assertSame(150, $compte());

        // Une fois validés, ni le choix du lot ni son annulation ne les retirent : ils s'invalident un par un, avec motif
        $this->actingAs($agent)->post(route('reprise.decision', $lot).'?valide=0')->assertOk();
        $this->assertSame(150, $compte());
        $this->actingAs($agent)->postJson(route('reprise.annuler', $lot))->assertStatus(422);
        $this->assertSame(2, Transport::count());

        foreach (Transport::all() as $t) {
            $this->actingAs($agent)->postJson(route('dossiers.invalider', ['transport', $t->id]))->assertStatus(422);
            $this->actingAs($agent)->postJson(route('dossiers.invalider', ['transport', $t->id]), ['motif' => 'Document de test erroné'])->assertOk();
        }
        $this->assertSame(0, $compte());
        $this->assertSame(2, Transport::where('dossier_valide', false)->count());
        $this->assertSame(2, \App\Models\Invalidation::where('action', 'invalidation')->whereNotNull('motif')->count());
        $this->actingAs($agent)->get(route('reprise.show', $lot))->assertOk()->assertSee('tous non validés');
    }
}
