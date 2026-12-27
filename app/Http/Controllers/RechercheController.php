<?php

namespace App\Http\Controllers;

use App\Repositories\ReferentielRepository;
use App\Services\RechercheService;
use Illuminate\Http\Request;

/** Recherche globale (en-tête) et multicritère. */
class RechercheController extends Controller
{
    public function __construct(private RechercheService $service, private ReferentielRepository $refs) {}

    public function index(Request $r)
    {
        $this->authorize('consulter');
        $f = array_filter($r->validate([
            'q' => ['nullable', 'string', 'max:120'], 'famille' => ['nullable', 'in:coupe,transport,historique'],
            'type' => ['nullable', 'integer'], 'annee' => ['nullable', 'integer', 'min:1950', 'max:2100'], 'mois' => ['nullable', 'integer', 'min:1', 'max:12'],
            'prefecture' => ['nullable', 'string', 'max:100'], 'statut' => ['nullable', 'in:'.implode(',', array_keys(RechercheService::STATUTS))],
        ]), 'filled');

        return view('recherche.index', [
            'f' => $f,
            'resultats' => $f ? $this->service->rechercher($f, $r->user()) : [],
            'types' => $this->refs->types(null, $r->user()->idsTypesAutorises()),
        ]);
    }
}
