<?php

namespace App\Http\Controllers;

use App\Repositories\ReferentielRepository;
use App\Services\StatistiqueService;
use Illuminate\Http\Request;

class AccueilController extends Controller
{
    public function __invoke(Request $r, StatistiqueService $stats, ReferentielRepository $refs)
    {
        $this->authorize('consulter');

        return $this->liste($r, 'accueil.index', 'accueil.contenu',
            $stats->accueil($r->user(), $r->only('type', 'periode')) + ['types' => $refs->types(null, $r->user()->idsTypesAutorises())]);
    }
}
