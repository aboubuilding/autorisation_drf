<?php

namespace Tests\Feature;

use App\Models\{AutorisationCitee, AutorisationCoupe, FichierTransportHistorique, Operateur, Parametre, TransportHistorique};
use App\Services\TransportsHistoriques\{AutorisationsCiteesService, TransportsHistoriquesService};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{File, Storage};
use PhpOffice\PhpWord\{IOFactory, PhpWord};
use Tests\{Donnees, TestCase};

/**
 * Dossiers du Drive (un fichier par opérateur et par type, plusieurs autorisations par fichier), autorisations de coupe
 * et d'importation citées par les transports, quotas, quittances, rangement par sous-dossier et par année.
 */
class AutorisationsCiteesTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    /** Une autorisation de transport fictive, avec sa pièce d'origine, sa quittance et ses quantités. */
    private function acte(string $nom, string $origine, string $quittance, int $total, int $deja, int $quantite): array
    {
        return [
            'AUTORISATION DE TRANSPORT', 'DE GRUMES DE TECK',
            "Une autorisation de transport de cent ($quantite) grumes de teck, issues de $origine, suivant la quittance N°$quittance du 11 août 2020, se trouvant à Village Alpha, Préfecture de Fictive, Région Exemple, est accordée à Monsieur $nom, dans les conditions suivantes :",
            "Quantité totale : $total produits ;", "Quantité déjà transportée : $deja ;", "Quantité acquittée : $quantite produits ;", 'Quantité restante à acquitter : '.($total - $deja - $quantite).'.',
            'Itinéraire : ALPHA – BETA – LOME.', 'Lomé, le ______',
        ];
    }

    private function word(array ...$actes): string
    {
        $doc = new PhpWord;
        foreach ($actes as $paragraphes) {
            $section = $doc->addSection();
            foreach ($paragraphes as $p) {
                $section->addText(htmlspecialchars($p));
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'w');
        IOFactory::createWriter($doc, 'Word2007')->save($tmp);
        $contenu = file_get_contents($tmp);
        unlink($tmp);

        return $contenu;
    }

    public function test_dossiers_lus_liens_quotas_quittances_et_rangement(): void
    {
        $racine = storage_path('framework/testing/drive-dossiers');
        File::deleteDirectory($racine);
        $coupe = 'l’autorisation de coupe sélective N°12-T/FICTIF/DRF du 08 juillet 2020';
        $importation = 'l’autorisation d’importation N°005/FICTIF/DRF du 15 janvier 2020';
        // Un fichier par opérateur et par type : trois transports de la même coupe (le deuxième recopié deux fois)
        File::ensureDirectoryExists("$racine/TRANSPORT 2014 - 2015/Transport EXO");
        File::put("$racine/TRANSPORT 2014 - 2015/Transport EXO/EXEMPLE Kossi.docx", $this->word(
            $this->acte('EXEMPLE Kossi', $coupe, '000111', 300, 0, 100),
            $this->acte('EXEMPLE Kossi', $coupe, '000112', 300, 100, 100),
            array_map(fn ($l) => str_replace('Village Alpha', 'Village Alpha ', $l), $this->acte('EXEMPLE Kossi', $coupe, '000112', 300, 100, 100)),
        ));
        // Importation : 600 transportés pour 500 autorisés (quota dépassé)
        File::ensureDirectoryExists("$racine/TRANSPORT 2014 - 2015/AUTORISATION D'IMPORTATION");
        File::put("$racine/TRANSPORT 2014 - 2015/AUTORISATION D'IMPORTATION/FICTIF Ama.docx", $this->word(
            $this->acte('FICTIF Ama', $importation, '000201', 500, 0, 300),
            $this->acte('FICTIF Ama', $importation, '000202', 500, 300, 300),
        ));
        // Ancien dossier, lu une première fois, puis retiré de la liste des dossiers lus
        File::ensureDirectoryExists("$racine/DOCUMENTS2/TRANSPORTS");
        File::put("$racine/DOCUMENTS2/TRANSPORTS/MODELE Yao.docx", $this->word($this->acte('MODELE Yao', 'le constat N°01/TEST du 2 mai 2010', '000301', 50, 0, 50)));
        Parametre::definir('transports_historiques_racine', $racine, 'drive');
        $service = app(TransportsHistoriquesService::class);
        $service->inventorier();
        $service->lire();
        $this->assertSame(1, TransportHistorique::where('beneficiaire', 'MODELE Yao')->count());

        // Dossiers lus : seul TRANSPORT 2014 - 2015 ; l'ancien dossier est oublié avec ses actes
        Parametre::definir('transports_historiques_dossiers', "TRANSPORT 2014 - 2015\n", 'drive');
        $this->assertSame(['trouves' => 2, 'nouveaux' => 0], $service->inventorier());
        $this->assertSame(0, TransportHistorique::where('beneficiaire', 'MODELE Yao')->count());
        $this->assertSame(0, FichierTransportHistorique::where('chemin', 'like', 'DOCUMENTS2/%')->count());

        // Un acte de coupe de l'application, du même bénéficiaire, signé 18 jours avant la date citée : rattaché
        $acteCoupe = AutorisationCoupe::create(['type_autorisation_id' => $this->type('COUPE_ECLAIRCIE')->id, 'statut' => 'valide', 'source' => 'importe',
            'beneficiaire_id' => Operateur::create(['raison_sociale' => 'Monsieur EXEMPLE Kossi'])->id, 'annee' => 2020, 'date_signature' => '2020-06-20',
            'dossier_valide' => true, 'nb_pieds' => 12, 'created_by' => 1]);
        $this->assertSame(2, app(AutorisationsCiteesService::class)->reconstituer());

        $c = AutorisationCitee::where('nature', 'coupe')->sole();
        $this->assertSame(['12-T/FICTIF/DRF', '2020-07-08', 'EXEMPLE Kossi', $acteCoupe->id, 18], [$c->numero, $c->date_autorisation->toDateString(), $c->beneficiaire, $c->autorisation_coupe_id, $c->ecart_jours]);
        // Le transport recopié compte une fois : 200 transportés sur 300, restant 100
        $this->assertSame([300, 200, 100, 'non_atteint'], [$c->quantite_autorisee, $c->quantite_transportee, $c->quantite_restante, $c->statut_quota]);
        $this->assertSame(['000111', '000112'], collect($c->quittances)->pluck('numero')->all());
        $i = AutorisationCitee::where('nature', 'importation')->sole();
        $this->assertSame(['005/FICTIF/DRF', 500, 600, 'depasse', 2], [$i->numero, $i->quantite_autorisee, $i->quantite_transportee, $i->statut_quota, $i->nb_transports]);
        $acte = TransportHistorique::where('beneficiaire', 'EXEMPLE Kossi')->where('statut', 'retenu')->orderBy('id')->first();
        $this->assertSame(['000111', '2020-08-11', 'Transport EXO'], [$acte->quittance_numero, $acte->quittance_date->toDateString(), $acte->dossier_drive]);

        // Rangement : une copie par sous-dossier du Drive et par année ; l'original n'est pas modifié
        $empreinte = md5_file("$racine/TRANSPORT 2014 - 2015/Transport EXO/EXEMPLE Kossi.docx");
        $this->assertSame(2, $service->classer());
        Storage::disk('archive')->assertExists(TransportsHistoriquesService::RANGEMENT.'/Transport EXO/2020/EXEMPLE Kossi.docx');
        $this->assertSame([TransportsHistoriquesService::RANGEMENT.'/Transport EXO/2020/EXEMPLE Kossi.docx'], $acte->fichier->refresh()->classements);
        $this->assertSame($empreinte, md5_file("$racine/TRANSPORT 2014 - 2015/Transport EXO/EXEMPLE Kossi.docx"));

        foreach (['administrateur', 'directeur', 'agent_saisie'] as $role) {
            $u = $this->utilisateur($role);
            // Liste des transports : coupe ou importation liée, quittance ; filtres
            $this->actingAs($u)->get(route('transports.index'))->assertOk()->assertSee('Liée à')
                ->assertSee('N° 12-T/FICTIF/DRF du 08/07/2020')->assertSee(route('coupes.show', $acteCoupe), false)
                ->assertSee(route('citees.show', $i), false)->assertSee('Quittance N° 000111');
            $this->actingAs($u)->get(route('transports.index', ['coupe' => '12-T']))->assertOk()->assertSee('EXEMPLE Kossi')->assertDontSee('FICTIF Ama');
            $this->actingAs($u)->get(route('transports.index', ['liee' => 'importation']))->assertOk()->assertSee('FICTIF Ama')->assertDontSee('EXEMPLE Kossi');
            // Fiche de l'acte de coupe : transports liés et statut du quota
            $this->actingAs($u)->get(route('coupes.show', $acteCoupe))->assertOk()->assertSee('Autorisations de transport liées')
                ->assertSee('Quota non atteint')->assertSee('000112');
            // Suivi des quotas et fiche d'une autorisation citée
            $this->actingAs($u)->get(route('citees.index', ['nature' => 'coupe']))->assertOk()->assertSee('12-T/FICTIF/DRF')->assertSee('Acte de coupe dans l’application', false);
            $this->actingAs($u)->get(route('citees.show', $i))->assertOk()->assertSee('Quota dépassé')->assertSee('000202')->assertSee('reconstituée');
            $this->actingAs($u)->get(route('citees.export', ['nature' => 'importation']))->assertOk();
            // Importations reconstituées mêlées aux importations saisies
            $this->actingAs($u)->get(route('sources.index'))->assertOk()->assertSee('005/FICTIF/DRF')->assertSee('Reconstituée depuis le Drive');
            $this->actingAs($u)->get(route('sources.index', ['statut' => 'annulee']))->assertOk()->assertDontSee('005/FICTIF/DRF');
            $this->actingAs($u)->get(route('sources.index', ['origine' => 'application']))->assertOk()->assertDontSee('005/FICTIF/DRF');
            // Fiche du transport : quittance, importation citée et son quota
            $acteImp = TransportHistorique::where('beneficiaire', 'FICTIF Ama')->orderBy('id')->first();
            $this->actingAs($u)->get(route('transports-historiques.show', $acteImp))->assertOk()->assertSee('N° 000201')->assertSee('Autorisation d’importation', false)->assertSee('Quota dépassé');
        }
        // Statistiques : autorisations liées et quotas
        $this->actingAs($this->utilisateur('directeur'))->get(route('statistiques.tableau', ['periode' => 'tout']))->assertOk()
            ->assertSee('Autorisations liées (actes du Drive)')->assertSee('Quotas des coupes citées par les transports')->assertSee('Quotas des importations reconstituées');

        // Invalidation du dernier transport de l'importation : son quota est recalculé (300 sur 500, non atteint)
        $dernier = TransportHistorique::where('beneficiaire', 'FICTIF Ama')->where('quittance_numero', '000202')->sole();
        $this->actingAs($this->utilisateur('directeur'))->postJson(route('transports-historiques.invalider', $dernier), ['motif' => 'Erreur de démonstration'])->assertOk();
        $this->assertSame([300, 'non_atteint', 1], [$i->refresh()->quantite_transportee, $i->statut_quota, $i->nb_transports]);
    }

    public function test_cle_de_regroupement(): void
    {
        $this->assertSame(AutorisationsCiteesService::cle('coupe', '0059-T/MERF/SG/DRF', '2016-07-28', null), AutorisationsCiteesService::cle('coupe', '59-T / MERF/SG/DRF', '2016-07-01', 'X'));
        $this->assertNotSame(AutorisationsCiteesService::cle('coupe', '59-T/MERF/SG/DRF', '2016-07-28', null), AutorisationsCiteesService::cle('coupe', '59-T/MERF/SG/DRF', '2017-07-28', null));
        $this->assertNull(AutorisationsCiteesService::cle('importation', null, null, 'EXEMPLE Kossi'));
        $this->assertSame('Transport EXO', AutorisationsCiteesService::dossierDrive('TRANSPORT 2014 - 2015/Transport EXO/EXEMPLE Kossi.docx'));
        $this->assertSame('TRANSPORT 2014 - 2015', AutorisationsCiteesService::dossierDrive('TRANSPORT 2014 - 2015/EXEMPLE Kossi.docx'));
    }
}
