<?php

namespace Tests\Feature;

use App\Enums\StatutElement;
use App\Models\{ElementImport, FichierSurveille, LotImport, Parametre, TransportHistorique};
use App\Services\SurveillanceService;
use App\Services\TransportsHistoriques\TransportsHistoriquesService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Queue, Storage};
use PhpOffice\PhpWord\{IOFactory, PhpWord};
use Tests\{Donnees, TestCase};

/** Données entièrement fictives. */
class SurveillanceTest extends TestCase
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

    private function transport(string $nom, int $quantite): string
    {
        return $this->word(['AUTORISATION DE TRANSPORT', "Une autorisation de transport de cent ($quantite) planches ordinaires, suivant la quittance N°000222 du 3 mars 2021, "
            ."se trouvant à Village Beta, est accordée à Monsieur $nom, dans les conditions suivantes :"]);
    }

    private function coupe(string $lieu, int $pieds): string
    {
        return $this->word(['AUTORISATION DE COUPE D’ECLAIRCIE SELECTIVE',
            "Une autorisation de coupe d’éclaircie sélective de ($pieds) pieds de teck, d’un volume de (12,5) m3, sur une superficie de (2) ha, "
            ."au lieu-dit $lieu, est accordée à Monsieur EXEMPLE Fictif, dans les conditions suivantes :"]);
    }

    public function test_validation_automatique_des_nouveaux_actes_de_coupe(): void
    {
        Queue::fake();
        $coupes = storage_path('framework/testing/DOSSIERS_COUPE_AUTO');
        File::deleteDirectory($coupes);
        File::ensureDirectoryExists("$coupes/COUPE 2031");
        File::put("$coupes/COUPE 2031/un.docx", $this->coupe('Village Alpha', 40));
        File::put("$coupes/COUPE 2031/sans titre.docx", $this->word(['Note fictive sans titre']));
        Parametre::definir('coupes_surveillees_racine', $coupes, 'application');
        Parametre::definir('surveillance_validation_auto', '1', 'depot');
        $service = app(SurveillanceService::class);

        $lot = LotImport::findOrFail($service->executer()['coupes']['lots'][0]);
        (new \App\Jobs\AnalyserLot($lot->id))->handle(app(\App\Services\Reprise\RepriseService::class));

        // L'acte reconnu est validé (non vérifié) et compté ; la note sans titre reste à vérifier par l'agent
        $un = ElementImport::where('nom_fichier', 'un.docx')->firstOrFail();
        $this->assertSame(StatutElement::Valide, $un->statut);
        $acte = \App\Models\AutorisationCoupe::findOrFail($un->donnees_extraites['crees']['coupe_id']);
        $this->assertSame([true, false, 40], [$acte->dossier_valide, (bool) $acte->verifie, (int) $acte->nb_pieds]);
        $this->assertNotSame(StatutElement::Valide, ElementImport::where('nom_fichier', 'sans titre.docx')->value('statut'));
        // La copie de l'original est rangée à côté du document numéroté
        $this->assertSame(dirname($acte->chemin_archive), dirname(FichierSurveille::where('chemin', 'like', '%/un.docx')->value('chemin_classe')));

        // Même acte sous un autre nom (texte remanié) : écarté comme doublon
        File::put("$coupes/COUPE 2031/un bis.docx", $this->word(['AUTORISATION DE COUPE D’ECLAIRCIE SELECTIVE', 'Copie remaniée.',
            'Une autorisation de coupe d’éclaircie sélective de (40) pieds de teck, d’un volume de (12,5) m3, sur une superficie de (2) ha, '
            .'au lieu-dit Village Alpha, est accordée à Monsieur EXEMPLE Fictif, dans les conditions suivantes :']));
        $lot = LotImport::findOrFail($service->executer()['coupes']['lots'][0]);
        (new \App\Jobs\AnalyserLot($lot->id))->handle(app(\App\Services\Reprise\RepriseService::class));
        $this->assertSame(StatutElement::Doublon, ElementImport::where('nom_fichier', 'un bis.docx')->value('statut'));
        $this->assertSame(1, \App\Models\AutorisationCoupe::count());

        File::deleteDirectory($coupes);
    }

    public function test_un_fichier_ajoute_dans_un_dossier_surveille_est_detecte(): void
    {
        Queue::fake();
        $coupes = storage_path('framework/testing/DOSSIERS_COUPE');
        $transports = storage_path('framework/testing/DRF TRANSPORT');
        File::deleteDirectory($coupes);
        File::deleteDirectory($transports);
        File::ensureDirectoryExists("$coupes/COUPE TECK 2030");
        File::ensureDirectoryExists("$transports/TRANSPORT 2021");
        File::put("$coupes/COUPE TECK 2030/premier.docx", $this->word(['AUTORISATION DE COUPE', 'Document fictif numéro un']));
        File::put("$coupes/COUPE TECK 2030/notes.mp3", 'son');
        File::put("$transports/TRANSPORT 2021/acte un.docx", $this->transport('EXEMPLE Un', 100));
        Parametre::definir('coupes_surveillees_racine', $coupes, 'application');
        Parametre::definir('transports_historiques_racine', $transports, 'application');
        $service = app(SurveillanceService::class);

        $r = $service->executer();
        $this->assertSame(1, $r['coupes']['ajoutes']);
        $this->assertSame(['nouveaux' => 1, 'lus' => 1], array_intersect_key($r['transports'], ['nouveaux' => 0, 'lus' => 0]));
        $lot = LotImport::findOrFail($r['coupes']['lots'][0]);
        $this->assertStringContainsString('COUPE TECK 2030', $lot->dossier_source);
        $this->assertSame(StatutElement::AAnalyser, ElementImport::where('nom_fichier', 'premier.docx')->value('statut'));
        Storage::disk('archive')->assertExists('_HISTORIQUE_ORIGINAUX/lot-'.$lot->id.'/DOSSIERS_COUPE/COUPE TECK 2030/premier.docx');
        Queue::assertPushed(\App\Jobs\AnalyserLot::class);
        // Après l'analyse, une copie est rangée dans COUPES/<type>/<année>/ et visible parmi les actes du Drive
        (new \App\Jobs\AnalyserLot($lot->id))->handle(app(\App\Services\Reprise\RepriseService::class));
        $classe = FichierSurveille::where('chemin', 'like', '%premier.docx')->value('chemin_classe');
        $this->assertMatchesRegularExpression('#^COUPES/[A-Z_]+/(\d{4}|Sans année)/premier\.docx$#', $classe);
        Storage::disk('archive')->assertExists($classe);
        $this->assertSame(File::get("$coupes/COUPE TECK 2030/premier.docx"), Storage::disk('archive')->get($classe));
        $ligne = app(\App\Services\ActesDriveService::class)->lignes($this->utilisateur('agent_saisie'))->firstWhere('chemin', $classe);
        $this->assertNotNull($ligne);
        $this->assertSame('a_reprendre', $ligne['statut']);

        // Rien de nouveau : rien n'est ajouté
        $r = $service->executer();
        $this->assertSame([0, 0], [$r['coupes']['ajoutes'], $r['transports']['nouveaux']]);

        // Ajouts : un nouveau fichier de coupe, une copie d'un fichier déjà repris, un nouveau transport
        File::put("$coupes/COUPE TECK 2030/second.docx", $this->word(['AUTORISATION DE COUPE', 'Document fictif numéro deux']));
        File::copy("$coupes/COUPE TECK 2030/premier.docx", "$coupes/COUPE TECK 2030/copie de premier.docx");
        File::put("$transports/TRANSPORT 2021/acte deux.docx", $this->transport('EXEMPLE Deux', 120));
        $r = $service->executer();
        $this->assertSame(['nouveaux' => 2, 'ajoutes' => 1, 'deja' => 1], array_intersect_key($r['coupes'], ['nouveaux' => 0, 'ajoutes' => 0, 'deja' => 0]));
        $this->assertSame(1, $r['transports']['nouveaux']);
        $this->assertSame('deja_present', FichierSurveille::where('chemin', 'like', '%copie de premier.docx')->value('resultat'));
        $this->assertSame(2, TransportHistorique::where('statut', 'retenu')->count());

        // Un fichier de DOSSIERS_COUPE reconnu comme transport est rangé avec les transports et reste parmi les actes du Drive
        $second = FichierSurveille::where('chemin', 'like', '%/second.docx')->firstOrFail();
        $second->element->update(['type_detecte' => 'TRANSPORT_BILLES_TECK', 'statut' => StatutElement::AVerifier]);
        $service->classerCoupes();
        $classe = $second->fresh()->chemin_classe;
        $this->assertMatchesRegularExpression('#^TRANSPORTS/TRANSPORT_BILLES_TECK/\d{4}/second\.docx$#', $classe);
        Storage::disk('archive')->assertExists($classe);
        $this->assertContains($classe, app(\App\Services\ActesDriveService::class)->fichiers());

        // Un transport modifié à la même place est relu au passage complet ; l'ancienne version disparaît
        File::put("$transports/TRANSPORT 2021/acte un.docx", $this->transport('EXEMPLE Un', 150));
        touch("$transports/TRANSPORT 2021/acte un.docx", time() + 60);
        $this->assertSame(0, $service->executer()['transports']['nouveaux']);
        $r = $service->executer(true);
        $this->assertSame(1, $r['transports']['nouveaux']);
        $this->assertSame([120, 150], TransportHistorique::where('statut', 'retenu')->orderBy('nb_produits')->pluck('nb_produits')->all());
        $this->assertNotNull(Parametre::valeur('tache.surveillance'));

        Storage::disk('archive')->deleteDirectory(TransportsHistoriquesService::RANGEMENT);
        File::deleteDirectory($coupes);
        File::deleteDirectory($transports);
    }
}
