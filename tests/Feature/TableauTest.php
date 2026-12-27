<?php

namespace Tests\Feature;

use App\Support\Tableau;
use Tests\TestCase;

class TableauTest extends TestCase
{
    public function test_le_surplus_de_colonnes_est_reuni_sans_rien_perdre(): void
    {
        $titres = range('a', 'i');
        $this->assertSame(['a', 'b', 'c', 'Détails'], Tableau::entetes($titres, 4));
        $ligne = Tableau::ligne($titres, $titres, 4);
        $this->assertCount(4, $ligne);
        $this->assertSame(array_slice($titres, 3), array_values($ligne[3]));
    }

    public function test_toutes_les_listes_tiennent_en_six_colonnes(): void
    {
        foreach (glob(resource_path('views/*/*.blade.php')) as $fichier) {
            preg_match_all('#<x-slot:entetes>(.*?)</x-slot:entetes>|<thead>(.*?)</thead>#s', file_get_contents($fichier), $blocs);
            foreach ($blocs[0] as $bloc) {
                if (str_contains($fichier, 'exports') || str_contains($bloc, '@foreach')) {
                    continue; // exports complets ; colonnes variables ramenées à six par App\\Support\\Tableau
                }
                $bloc = preg_replace('#@isset.*?@endisset#s', '<th></th><th></th>', $bloc);
                $this->assertLessThanOrEqual(6, preg_match_all('#<th[\s>]#', $bloc), $fichier);
            }
        }
    }
}
