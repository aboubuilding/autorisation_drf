<?php

namespace App\Http\Controllers;

use App\Models\FichierArchive;
use App\Repositories\{DossierRepository, ReferentielRepository};
use App\Services\ArchiveService;
use App\Support\Liste;
use Illuminate\Http\Request;

/** Explorateur des archives par type et par année. */
class ArchiveController extends Controller
{
    public function __construct(private ArchiveService $archive, private DossierRepository $repo, private ReferentielRepository $refs) {}

    public function index(Request $r)
    {
        $this->authorize('consulter');
        $famille = $r->query('famille') === 'coupe' ? 'coupe' : 'transport';
        $classe = $this->repo->modele($famille);
        $lignes = $classe::dansPortee($r->user())->whereNotNull('numero_seq')->with('type', 'fichiers')
            ->when($r->filled('type'), fn ($q) => $q->where($classe::COLONNE_TYPE, $r->query('type')))
            ->when($r->filled('annee'), fn ($q) => $q->where('annee', (int) $r->query('annee')))
            ->when($r->filled('numero'), fn ($q) => $q->where('numero_complet', 'like', Liste::motif($r->query('numero'))))
            ->orderByDesc('annee')->orderByDesc('numero_seq')->paginate(20)->withQueryString();

        return $this->liste($r, 'archives.index', 'archives.liste', ['lignes' => $lignes, 'archive' => $this->archive,
            'types' => $this->refs->types(null, $r->user()->idsTypesAutorises())]);
    }

    public function verifier(FichierArchive $fichier)
    {
        $this->authorize('consulter');
        $d = $fichier->objet;
        abort_unless($d, 404);
        abort_unless($r = $this->archive->disque()->exists($fichier->chemin), 404, 'Fichier absent de l’archive.');
        if (hash('sha256', $this->archive->disque()->get($fichier->chemin)) !== $fichier->sha256) {
            throw new \App\Exceptions\RegleMetier('Empreinte différente : le fichier a été modifié.');
        }

        return $this->ok('Empreinte conforme.');
    }
}
