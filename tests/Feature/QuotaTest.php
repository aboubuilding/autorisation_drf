<?php

namespace Tests\Feature;

use App\Enums\{StatutDossier, StatutSource};
use App\Exceptions\RegleMetier;
use App\Services\{DossierService, QuotaService, SourceService};
use App\Services\Document\BalisesService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\{Donnees, TestCase};

class QuotaTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_total_deja_acquitte_restant_et_instantane_fige(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $premier = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 200]), $directeur);
        $this->travel(1)->seconds();
        $second = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 300, 'CHEVRON_2_6_BR' => 500]), $directeur);

        $ligne = fn ($t) => $t->lignes()->where('produit_id', $this->produit('PLANCHE_BB_5M'))->first();
        $this->assertSame([1000, 0, 200, 800], [$ligne($premier)->total_autorise, $ligne($premier)->deja_transporte, $ligne($premier)->quantite, $ligne($premier)->restant]);
        $this->assertSame([1000, 200, 300, 500], [$ligne($second)->total_autorise, $ligne($second)->deja_transporte, $ligne($second)->quantite, $ligne($second)->restant]);
        // Un produit non transporté figure aussi dans l'instantané (les totaux du document l'incluent)
        $this->assertSame(2, $premier->lignes()->count());

        // L'instantané du premier ne bouge pas quand le quota évolue
        app(DossierService::class)->annuler($second, $directeur, 'Test');
        $this->assertSame(800, $ligne($premier)->restant);
        $this->assertSame(800, app(QuotaService::class)->situation($source->refresh())[$this->produit('PLANCHE_BB_5M')]['restant']);
    }

    public function test_tout_depassement_est_bloque(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 100]);
        $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 80]));
        $trop = $this->brouillon($source, ['PLANCHE_BB_5M' => 21]);

        $this->expectException(RegleMetier::class);
        $this->expectExceptionMessage('Dépassement');
        app(DossierService::class)->etablir($trop, $this->utilisateur('agent_saisie'));
    }

    public function test_un_brouillon_est_refuse_si_le_quota_est_pris_entre_temps(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 100]);
        $circuit = app(DossierService::class);
        $a = $this->brouillon($source, ['PLANCHE_BB_5M' => 70]);
        $b = $this->brouillon($source, ['PLANCHE_BB_5M' => 70]);
        $agent = $this->utilisateur('agent_saisie');
        $circuit->etablir($a, $agent);

        try {
            $circuit->etablir($b, $agent);
            $this->fail('L’établissement devait être refusé.');
        } catch (RegleMetier) {
            $this->assertSame(StatutDossier::Brouillon, $b->refresh()->statut);
            $this->assertNull($b->numero_seq);
        }
    }

    public function test_seuls_les_dossiers_valides_sont_comptes(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 100]);
        $circuit = app(DossierService::class);
        $t = $this->brouillon($source, ['PLANCHE_BB_5M' => 60]);
        $circuit->etablir($t, $this->utilisateur('agent_saisie'));
        $restant = fn () => (int) DB::table('v_solde_importation')->where('autorisation_importation_id', $source->id)->value('restant');
        $compte = fn () => (int) DB::table('v_transports_mensuels')->sum('quantite');

        // En attente de décision : le quota est réservé, rien dans les statistiques
        $this->assertSame([40, 0], [$restant(), $compte()]);
        $circuit->decider($t->refresh(), true);
        $this->assertSame([40, 60], [$restant(), $compte()]);
        $circuit->decider($t->refresh(), false);
        $this->assertSame([100, 0], [$restant(), $compte()]);

        // Le quota libéré a été repris par un autre dossier : on ne peut plus revenir à « validé »
        $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 50]));
        $this->expectException(RegleMetier::class);
        $this->expectExceptionMessage('Dépassement');
        $circuit->decider($t->refresh(), true);
    }

    public function test_soldee_quand_tout_est_transporte_puis_rouverte_apres_annulation(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 50]);
        $directeur = $this->utilisateur('directeur');
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 50]), $directeur);
        $this->assertSame(StatutSource::Soldee, $source->refresh()->statut);
        $this->assertSame('00', app(BalisesService::class)->pour($t)['qte_restante']);

        app(DossierService::class)->annuler($t, $directeur, 'Test');
        $this->assertSame(StatutSource::Ouverte, $source->refresh()->statut);
    }

    public function test_quantite_autorisee_jamais_sous_le_deja_transporte(): void
    {
        $source = $this->source(['PLANCHE_BB_5M' => 100]);
        $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 60]));

        $this->expectException(RegleMetier::class);
        app(SourceService::class)->enregistrer($source->refresh(), ['type_transport_id' => $source->type_transport_id,
            'operateur_id' => $source->operateur_id, 'motif' => 'Correction',
            'lignes' => [['produit_id' => $this->produit('PLANCHE_BB_5M'), 'quantite_autorisee' => 50]]], $this->utilisateur('directeur'));
    }

    public function test_validation_archive_pdf_json_et_empreinte_puis_annulation(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 5]), $directeur);
        $disque = Storage::disk('archive');
        $base = 'TRANSPORTS/TRANSPORT_PLANCHES_CHEVRONS/'.$t->annee.'/TRANSPORT_PLANCHES_CHEVRONS-'.$t->annee.'-0001';

        $disque->assertExists(["$base.pdf", "$base.json"]);
        $this->assertSame(hash('sha256', $disque->get("$base.pdf")), $t->sha256_pdf);
        $json = json_decode($disque->get("$base.json"), true);
        $this->assertSame([$t->uuid, 'valide', '0001', 'PLANCHE_BB_5M'], [$json['uuid'], $json['statut'], $json['numero'], $json['lignes'][0]['produit']]);
        $this->assertSame(1500, $json['totaux']['total']);

        $pdf = $disque->get("$base.pdf");
        app(DossierService::class)->annuler($t, $directeur, 'Test');
        $this->assertSame('annule', json_decode($disque->get("$base.json"), true)['statut']);
        $this->assertSame($pdf, $disque->get("$base.pdf"));
    }

    public function test_les_vues_statistiques_excluent_brouillons_et_annules(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 5]), $directeur);
        $annule = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 7]), $directeur);
        app(DossierService::class)->annuler($annule, $directeur, 'Test');
        $this->brouillon($source, ['PLANCHE_BB_5M' => 9]);

        $this->assertEquals(5, DB::table('v_transports_mensuels')->sum('quantite'));
        $this->assertEquals(995, DB::table('v_solde_importation')->where('autorisation_importation_id', $source->id)
            ->where('produit_id', $this->produit('PLANCHE_BB_5M'))->value('restant'));
    }

    public function test_impression_comptee_et_transport_fige_apres_validation(): void
    {
        $source = $this->source();
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 5]));
        $circuit = app(DossierService::class);
        $circuit->imprimer($t);
        $circuit->imprimer($t->refresh());
        $this->assertSame([2, StatutDossier::Imprime], [$t->refresh()->nb_impressions, $t->statut]);

        $this->expectException(RegleMetier::class);
        app(\App\Services\TransportService::class)->enregistrer($t, ['autorisation_importation_id' => $source->id], $this->utilisateur('agent_saisie'));
    }

    public function test_quantite_deja_transportee_avant_la_mise_en_service(): void
    {
        $source = $this->source();
        $produit = $this->produit('PLANCHE_BB_5M');
        $ligne = $source->lignes()->where('produit_id', $produit)->first();
        $ligne->update(['quantite_anterieure' => $ligne->quantite_autorisee - 200]);
        $t = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 200]), $this->utilisateur('directeur'));
        $fige = $t->lignes()->where('produit_id', $produit)->first();

        $this->assertSame([(int) $ligne->quantite_autorisee - 200, 0], [(int) $fige->deja_transporte, (int) $fige->restant]);
        $this->assertSame(0, (int) DB::table('v_solde_importation')->where('autorisation_importation_id', $source->id)->where('produit_id', $produit)->value('restant'));
        $this->assertNotEmpty(app(QuotaService::class)->depassements($source->fresh(), [$produit => 1]));
    }
}
