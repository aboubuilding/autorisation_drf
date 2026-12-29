<?php

namespace Tests\Feature;

use App\Models\{AutorisationCoupe, FichierTransportHistorique, Operateur, Parametre, TransportHistorique};
use App\Services\TransportsHistoriques\AutorisationsCiteesService;
use App\Services\TransportsHistoriques\{ExtracteurTransport, TransportsHistoriquesService};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Storage};
use PhpOffice\PhpWord\{IOFactory, PhpWord};
use Tests\{Donnees, TestCase};

class TransportsHistoriquesTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private const ACTE = [
        'N°___________T/DRF/DF', 'AUTORISATION DE TRANSPORT', 'DE GRUMES DE TECK',
        'Une autorisation de transport de quatre-vingt-quinze (95) grumes et cinquante-cinq (55) grumelles de teck, issues de l’autorisation de coupe sélective N°12-T/FICTIF/DRF du 08 juillet 2020, suivant la quittance N°000111 du 11 août 2020, se trouvant à Village Alpha, Préfecture de Fictive, Région Exemple, est accordée à Monsieur EXEMPLE Kossi, cél : 00 00 00 00, dans les conditions suivantes :',
        'Quantité totale : 150 produits ;', 'Quantité déjà transportée : 00 ;', 'Quantité acquittée : 150 produits ;', 'Quantité restante à acquitter : 00.',
        'Itinéraire : ALPHA – BETA – LOME.', 'Monsieur EXEMPLE Kossi est tenu de s’acquitter des taxes de péage uniquement.', 'Lomé, le ______',
    ];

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

    public function test_extraction_des_donnees_dynamiques(): void
    {
        [$a] = app(ExtracteurTransport::class)->actes(self::ACTE);

        $this->assertSame(['EXEMPLE Kossi', 'Monsieur', null, 'T/DRF/DF', null], [$a['beneficiaire'], $a['civilite'], $a['qualite'], $a['serie'], $a['numero']]);
        $this->assertSame([['grumes', 95, 'grume'], ['grumelles de teck', 55, 'grumelle']], array_map(fn ($p) => array_values($p), $a['produits']));
        $this->assertSame([150, 0, 150, 0, 150], [$a['quantite_totale'], $a['quantite_deja'], $a['quantite_transportee'], $a['quantite_restante'], $a['nb_produits']]);
        $this->assertSame(['Village Alpha', 'Fictive', 'Exemple', 'ALPHA – BETA – LOME'], [$a['localite'], $a['prefecture'], $a['region'], $a['itineraire']]);
        $this->assertSame(['peage', 'coupe', true, 'retenu'], [$a['regime'], $a['categorie'], $a['teck'], $a['statut']]);
        $this->assertSame([['coupe', '12-T/FICTIF/DRF', '2020-07-08'], ['quittance', '000111', '2020-08-11']], array_map(fn ($p) => array_values($p), $a['pieces']));
        // Le téléphone n'est pas relevé
        $this->assertStringNotContainsString('00 00', json_encode($a));
    }

    public function test_formulations_variees(): void
    {
        $e = app(ExtracteurTransport::class);
        // Sans « de » ni « à », téléphone collé au nom
        [$a] = $e->actes(['AUTORISATION DE TRANSPORT', 'Une autorisation de transport deux cents (200) planches ordinaires (bois blanc) et cent (100) chevrons, '
            .'se trouvant à Ville-Exemple, est, sur sa demande en date du 12 mars 2009, accordée Monsieur EXEMPLE Kodjo Cel : 00 00 00 00, dans les conditions suivantes :']);
        $this->assertSame('retenu', $a['statut']);
        $this->assertSame(300, $a['nb_produits']);
        $this->assertSame('EXEMPLE Kodjo', $a['beneficiaire']);
        // Nombre seulement en lettres, « en faveur de »
        [$b] = $e->actes(['AUTORISATION DE TRANSPORT', 'Une autorisation de transport de deux cent cinquante billes de teck, suivant le constat N°01/TEST du 2 mai 2010, '
            .'en faveur de Madame FICTIVE Ama, dans les conditions suivantes :']);
        $this->assertSame(250, $b['nb_produits']);
        $this->assertSame('FICTIVE Ama', $b['beneficiaire']);
        $this->assertSame('billes de teck', $b['produits'][0]['libelle']);
    }

    public function test_lecture_du_dossier_dedoublonnage_et_rangement(): void
    {
        $racine = storage_path('framework/testing/drf-transport');
        File::deleteDirectory($racine);
        File::ensureDirectoryExists("$racine/TRANSPORT 2020/Teck");
        File::ensureDirectoryExists("$racine/SAUVEGARDE/TRANSPORTS");
        File::ensureDirectoryExists("$racine/Divers");
        $acte = $this->word(self::ACTE);
        File::put("$racine/TRANSPORT 2020/Teck/EXEMPLE Kossi.docx", $acte);
        // Même acte enregistré sous un autre nom : un seul compté
        File::put("$racine/SAUVEGARDE/TRANSPORTS/copie.docx", $acte);
        File::put("$racine/TRANSPORT 2020/Teck/lettre.docx", $this->word(['Objet : demande de renseignements', 'Monsieur le Directeur,']));
        File::put("$racine/TRANSPORT 2020/Teck/modele.docx", $this->word(['AUTORISATION DE TRANSPORT', 'Une autorisation de transport de ……… est accordée à Monsieur ………, dans les conditions suivantes :']));
        File::put("$racine/Divers/sans rapport.docx", $acte);
        Parametre::definir('transports_historiques_racine', $racine, 'drive');
        $service = app(TransportsHistoriquesService::class);
        $originaux = collect(File::allFiles($racine))->mapWithKeys(fn ($f) => [$f->getPathname() => md5_file($f->getPathname())]);

        $this->assertSame(['trouves' => 4, 'nouveaux' => 4], $service->inventorier());
        $this->assertSame(4, $service->lire());
        $this->assertSame(['doublon' => 1, 'incomplet' => 1, 'retenu' => 1], TransportHistorique::selectRaw('statut, COUNT(*) n')->groupBy('statut')->pluck('n', 'statut')->map(fn ($n) => (int) $n)->sortKeys()->all());
        $retenu = TransportHistorique::where('statut', 'retenu')->first();
        $this->assertSame([2020, 'piece', '2020-08-11'], [$retenu->annee, $retenu->annee_source, $retenu->date_reference->toDateString()]);
        $this->assertSame('sans_transport', FichierTransportHistorique::where('nom_fichier', 'lettre.docx')->value('statut'));

        $this->assertSame(1, $service->classer());
        // Rangement par sous-dossier du Drive (celui du fichier retenu) et par année
        $fichier = $retenu->fichier->refresh();
        $rangement = TransportsHistoriquesService::RANGEMENT.'/'.AutorisationsCiteesService::dossierDrive($fichier->chemin).'/2020/'.$fichier->nom_fichier;
        $this->assertSame([$rangement], $fichier->classements);
        Storage::disk('archive')->assertExists($rangement);
        // Une nouvelle vérification ne relit rien ; les originaux sont intacts
        $this->assertSame(['trouves' => 4, 'nouveaux' => 0], $service->inventorier());
        foreach ($originaux as $chemin => $empreinte) {
            $this->assertSame($empreinte, md5_file($chemin));
        }

        foreach (['administrateur', 'directeur', 'agent_saisie'] as $role) {
            $u = $this->utilisateur($role);
            $this->actingAs($u)->get(route('transports-historiques.index'))->assertOk()->assertSee('EXEMPLE Kossi');
            $this->actingAs($u)->get(route('transports-historiques.index', ['annee' => 2019]))->assertOk()->assertDontSee('EXEMPLE Kossi</a>', false);
            $this->actingAs($u)->get(route('transports-historiques.show', $retenu))->assertOk()->assertSee('000111');
            $this->actingAs($u)->get(route('transports-historiques.fichier', $retenu->fichier_id))->assertOk();
            $this->actingAs($u)->get(route('transports-historiques.export'))->assertOk();
        }
        $this->actingAs($this->utilisateur('directeur'))->postJson(route('transports-historiques.lancer'))->assertForbidden();
        // « Vérifier le Drive » : lancé en tâche de fond, avancement consultable (ici, file synchrone : terminée aussitôt)
        File::put("$racine/TRANSPORT 2020/Teck/nouveau.docx", $this->word(array_map(fn ($l) => str_replace('EXEMPLE Kossi', 'MODELE Ama', $l), self::ACTE)));
        $this->actingAs($this->utilisateur('agent_saisie'))->postJson(route('transports-historiques.lancer'))->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'arrière-plan'));
        $this->actingAs($this->utilisateur('directeur'))->getJson(route('transports-historiques.verification'))->assertOk()
            ->assertJsonPath('data.etat', 'terminee')->assertJsonPath('data.actes', 1);
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index'))->assertSee('data-verification-drive', false)->assertSee('MODELE Ama');

        // Reporting par préfecture (préfecture lue dans l'acte : « Fictive », absente du référentiel)
        $this->actingAs($this->utilisateur('directeur'))->get(route('statistiques.rapports', ['rapport' => 'par_prefecture']))->assertOk()
            ->assertSee('Préfecture non reconnue')->assertSee('Transports lus dans le Drive');

        // Type déduit du titre (« de grumes de teck ») : l'acte figure dans la liste des autorisations de transport et son type dans le menu
        $this->assertSame('TRANSPORT_GRUMES', $retenu->refresh()->type->code);
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index'))->assertOk()
            ->assertSee('EXEMPLE Kossi')->assertSee('Lu dans le Drive')->assertSee('Transport de grumes et grumelles');
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index', ['type' => $retenu->type_transport_id]))->assertOk()->assertSee('EXEMPLE Kossi');
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index', ['origine' => 'application']))->assertOk()->assertDontSee('EXEMPLE Kossi');
        $this->actingAs($this->utilisateur('directeur'))->get(route('tableau-de-bord', ['periode' => 'tout']))->assertOk()->assertSee('Dont lus dans le Drive')->assertDontSee('Anciens transports');

        // Statut administratif : VALIDE par défaut, compté avec les transports dans les statistiques ; invalidé avec motif, puis rétabli
        $this->assertTrue($retenu->refresh()->valide);
        $this->actingAs($this->utilisateur('administrateur'))->get(route('statistiques.tableau', ['periode' => 'tout']))->assertOk()
            ->assertSee('Quantités par famille de produits (actes du Drive)')->assertSee('EXEMPLE Kossi')->assertDontSee('Aucun transport validé sur la période');

        // Autorisation de coupe citée (N°12-T/FICTIF/DRF du 08 juillet 2020) : absente de la base, puis reconnue par date et bénéficiaire
        $admin = $this->utilisateur('administrateur');
        $this->actingAs($admin)->get(route('transports-historiques.show', $retenu))->assertOk()
            ->assertSee('N° 12-T/FICTIF/DRF')->assertSee('elle est seulement mentionnée', false);
        $coupe = AutorisationCoupe::create(['type_autorisation_id' => $this->type('COUPE_ECLAIRCIE')->id, 'statut' => 'valide', 'source' => 'importe',
            'beneficiaire_id' => Operateur::create(['raison_sociale' => 'Monsieur EXEMPLE Kossi'])->id, 'annee' => 2020, 'date_signature' => '2020-07-08',
            'dossier_valide' => true, 'nb_pieds' => 12, 'created_by' => 1]);
        $this->actingAs($admin)->get(route('transports-historiques.show', $retenu))->assertOk()
            ->assertSee('Autorisation de coupe probable')->assertSee(route('coupes.show', $coupe), false)->assertDontSee('À vérifier')
            // Détail de la coupe en modale, sans quitter l'autorisation de transport
            ->assertSee('data-bs-target="#coupe-'.$coupe->id.'"', false)->assertSee('id="coupe-'.$coupe->id.'"', false);

        // Filtre « Opérateur » : les noms lus dans le Drive sont proposés et filtrent la liste
        $this->actingAs($this->utilisateur('directeur'))->getJson(route('transports.operateurs', ['q' => 'EXEMPLE']))->assertOk()
            ->assertJsonFragment(['id' => 'EXEMPLE Kossi', 'text' => 'EXEMPLE Kossi']);
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index', ['operateur' => 'EXEMPLE Kossi']))->assertOk()->assertSee('Lu dans le Drive');
        $this->actingAs($this->utilisateur('directeur'))->get(route('transports.index', ['operateur' => 'NOM INCONNU']))->assertOk()->assertDontSee('Lu dans le Drive');
        $directeur = $this->utilisateur('directeur');
        $this->actingAs($directeur)->postJson(route('transports-historiques.invalider', $retenu))->assertStatus(422);
        // Chiffres du Drive en cache : calculés une fois, puis recalculés dès qu'un acte est invalidé
        $stats = app(\App\Services\StatistiqueService::class);
        $avant = $stats->tableau($directeur, [])['drive'];
        $this->assertGreaterThan(0, $avant);
        $this->actingAs($directeur)->postJson(route('transports-historiques.invalider', $retenu), ['motif' => 'Acte de démonstration erroné'])->assertOk();
        $this->assertFalse($retenu->refresh()->valide);
        $this->assertSame($avant - 1, $stats->tableau($directeur, [])['drive']);
        $this->actingAs($directeur)->get(route('transports-historiques.index'))->assertOk()->assertDontSee('EXEMPLE Kossi</a>', false);
        $this->actingAs($directeur)->get(route('transports-historiques.index', ['statut' => 'invalide']))->assertOk()->assertSee('EXEMPLE Kossi');
        $this->actingAs($directeur)->get(route('transports-historiques.show', $retenu))->assertOk()->assertSee('INVALIDÉ')->assertSee('Acte de démonstration erroné');
        $this->actingAs($this->utilisateur('agent_saisie'))->postJson(route('transports-historiques.retablir', $retenu))->assertOk();
        $this->assertTrue($retenu->refresh()->valide);
        $this->assertSame(2, $retenu->invalidations()->count());

        // Aperçu du fichier dans la fiche ; présence dans le menu des autorisations de transport, par origine
        $this->actingAs($directeur)->get(route('transports-historiques.show', $retenu))->assertOk()
            ->assertSee(route('transports-historiques.apercu', $retenu->fichier), false)
            ->assertDontSee('Anciens transports');
        $apercu = $this->actingAs($directeur)->get(route('transports-historiques.apercu', $retenu->fichier))->assertOk()->assertSee('quatre-vingt-quinze');
        $this->assertStringContainsString('sandbox', $apercu->headers->get('Content-Security-Policy'));
        Storage::disk('archive')->deleteDirectory(TransportsHistoriquesService::RANGEMENT);
        File::deleteDirectory($racine);
    }
}
