<?php

namespace Tests\Feature;

use App\Models\{AutorisationCoupe, Essence, Transport};
use App\Services\Reprise\ExtracteurService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\{Donnees, TestCase};

class MasseTest extends TestCase
{

    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_les_informations_variables_d_un_acte_de_coupe_sont_extraites(): void
    {
        $paragraphes = [
            'N°__________/MERFPCCC/CAB/SG/DRF',
            'AUTORISATION DE COUPE D’ECLAIRCIE SELECTIVE',
            'Vu la demande d’autorisation de coupe en date du 07 mai 2026, adressée par Monsieur EXEMPLE Kossi, cultivateur demeurant à Villedeux, Préfecture de Haho, s/c Monsieur MODELE Yao, cél : 00 00 00 00 ;',
            'Vu la fiche d’étude sylvicole N°017/2026/ESSAI en date du 27 juillet 2026 ;',
            'Une autorisation de coupe d’éclaircie sélective de mille deux cents (1200) pieds de teck (Tectona grandis), d’un volume total de trois cent dix-huit virgule quatre cent onze (318,411) m3, d’une superficie de trois (03) ha, se trouvant à Villeun au lieu-dit Essai, commune de Haho 2, Préfecture de Haho, Région des Plateaux-Est, est accordée à Monsieur EXEMPLE Kossi.',
        ];
        $d = app(ExtracteurService::class)->extraire(['paragraphes' => $paragraphes, 'surlignes' => [], 'texte' => implode("\n", $paragraphes)]);

        $this->assertNull($d['numero']);
        $this->assertNull($d['date_signature']);
        $this->assertSame([1200, 318.411, 3.0, 'Essai', 'Haho 2', 'Haho', 'Plateaux-Est', 'cultivateur', 'Villedeux', '00 00 00 00'],
            [$d['nb_pieds'], $d['volume_m3'], $d['superficie_ha'], $d['lieu_dit'], $d['commune'], $d['prefecture'], $d['region'], $d['qualite'], $d['domicile'], $d['telephone']]);
        $this->assertSame(['demande', 'fiche_etude_sylvicole'], array_column($d['references'], 'nature'));
        $this->assertSame('2026-05-07', $d['references'][0]['date_reference']);
    }

    public function test_saisie_en_masse_de_coupes(): void
    {
        $type = $this->type('COUPE_ECLAIRCIE');
        $this->actingAs($this->utilisateur('agent_saisie'))->get(route('masse.create', ['type' => $type->id]))->assertOk()->assertSee('Créer les brouillons');
        $this->postJson(route('masse.store'), ['type_id' => $type->id, 'essence_id' => Essence::value('id'), 'lignes' => [
            ['nom' => 'EXEMPLE Un', 'nb_pieds' => 10, 'date_demande' => '2026-05-07'], ['nom' => 'EXEMPLE Deux', 'nb_pieds' => 20], ['nom' => ''],
        ]])->assertOk();

        $this->assertSame(2, AutorisationCoupe::where('statut', 'brouillon')->count());
    }

    public function test_saisie_en_masse_de_transports_tout_ou_rien_sur_le_quota(): void
    {
        $source = $this->source();
        $produit = $this->produit('PLANCHE_BB_5M');
        $autorise = (int) $source->lignes()->where('produit_id', $produit)->value('quantite_autorisee');
        $envoyer = fn (int $a, int $b) => $this->actingAs($this->utilisateur('agent_saisie'))->postJson(route('masse.store'), [
            'type_id' => $source->type_transport_id, 'autorisation_importation_id' => $source->id,
            'lignes' => [['quantites' => [$produit => $a]], ['quantites' => [$produit => $b]]]]);

        $envoyer($autorise, 1)->assertStatus(422);
        $this->assertSame(0, Transport::count());
        $envoyer(5, 6)->assertOk();
        $this->assertSame(2, Transport::where('statut', 'brouillon')->count());
    }
}
