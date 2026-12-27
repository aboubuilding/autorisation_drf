<?php

namespace App\Http\Controllers;

use App\Repositories\ReferentielRepository;
use App\Services\{StatistiqueService, SuiviPeriodeService};
use Illuminate\Http\Request;

class AccueilController extends Controller
{
    public function __invoke(Request $r, StatistiqueService $stats, SuiviPeriodeService $suivi, ReferentielRepository $refs)
    {
        $this->authorize('consulter');
        $periode = $r->query('periode');
        $f = $suivi->periode(['periode' => isset(SuiviPeriodeService::PERIODES[$periode]) && $periode !== 'perso' ? $periode : 'annee']
            + array_filter($r->only('type'), 'filled'));

        return $this->liste($r, 'accueil.index', 'accueil.contenu',
            $stats->accueil($r->user(), $f) + ['filtres' => $f, 'types' => $refs->types(null, $r->user()->idsTypesAutorises())]);
    }
}
