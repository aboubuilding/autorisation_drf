<?php

namespace Tests\Feature;

use App\Models\{CompteurNumero, Transport};
use App\Services\NumerotationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\{Donnees, TestCase};

class NumerotationTest extends TestCase
{
    use Donnees, RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    private function attribuer(string $code, string $date = '2026-03-01'): Transport
    {
        $t = new Transport;
        $t->setRelation('type', $this->type($code));
        DB::transaction(fn () => app(NumerotationService::class)->attribuer($t, \Illuminate\Support\Carbon::parse($date)));

        return $t;
    }

    public function test_numero_par_type_et_par_annee(): void
    {
        $this->assertSame('0001 BN/DRF/DADRF', $this->attribuer('TRANSPORT_PLANCHES_CHEVRONS')->numero_complet);
        $this->assertSame('0002 BN/DRF/DADRF', $this->attribuer('TRANSPORT_PLANCHES_CHEVRONS')->numero_complet);
        $this->assertSame('0001 T/DRF/DADRF', $this->attribuer('TRANSPORT_BILLES_TECK')->numero_complet);
        $this->assertSame(1, $this->attribuer('TRANSPORT_PLANCHES_CHEVRONS', '2027-01-02')->numero_seq);
    }

    public function test_la_serie_de_coupe_est_partagee(): void
    {
        $this->assertSame('0001/MERFPCCC/CAB/SG/DRF', $this->attribuer('RENOUVELLEMENT_DEGAGEMENT')->numero_complet);
        $this->assertSame('0002/MERFPCCC/CAB/SG/DRF', $this->attribuer('COUPE_ECLAIRCIE')->numero_complet);
        $this->assertSame(1, CompteurNumero::count());
    }

    public function test_sans_remise_a_zero_la_serie_continue(): void
    {
        $this->type()->update(['remise_zero_annuelle' => false]);
        $this->attribuer('TRANSPORT_PLANCHES_CHEVRONS', '2026-12-31');
        $this->assertSame(2, $this->attribuer('TRANSPORT_PLANCHES_CHEVRONS', '2027-01-01')->numero_seq);
    }

    public function test_un_numero_n_est_jamais_reattribue_apres_annulation(): void
    {
        $source = $this->source();
        $directeur = $this->utilisateur('directeur');
        $premier = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 10]), $directeur);
        app(\App\Services\DossierService::class)->annuler($premier, $directeur, 'Erreur de saisie');
        $second = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 10]), $directeur);

        $this->assertSame($premier->numero_seq + 1, $second->numero_seq);
        $this->assertNotNull($premier->refresh()->numero_complet);
    }

    public function test_l_index_unique_refuse_un_doublon(): void
    {
        $source = $this->source();
        $a = $this->valider($this->brouillon($source, ['PLANCHE_BB_5M' => 10]));
        $b = $this->brouillon($source, ['PLANCHE_BB_5M' => 10]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $b->update(['annee' => $a->annee, 'numero_seq' => $a->numero_seq]);
    }
}
