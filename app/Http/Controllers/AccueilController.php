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

    /** Écran du jour : coupes et transports signés ou ajoutés ce jour (aujourd'hui par défaut, ou un jour passé choisi). */
    public function jour(Request $r, StatistiqueService $stats)
    {
        $this->authorize('consulter');
        try {
            $jour = $r->filled('date') ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', (string) $r->query('date')) : today();
        } catch (\Throwable) {
            $jour = today();
        }
        if (! $jour || $jour->isAfter(today())) {
            $jour = today();
        }

        return view('accueil.jour', $stats->jour($r->user(), $jour) + ['jour' => $jour, 'aujourdhui' => $jour->isToday()]);
    }
}
