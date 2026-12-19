<?php

namespace App\Http\Controllers;

use App\Http\Requests\SourceRequest;
use App\Models\AutorisationSource;
use App\Repositories\{ReferentielRepository, SourceRepository};
use App\Services\{ArchiveService, ExportService, QuotaService, SourceService};
use App\Support\{Format, Liste};
use Illuminate\Http\Request;

class SourceController extends Controller
{
    private const TRIABLES = ['reference' => 'reference', 'date' => 'date_autorisation', 'restant' => 'restant', 'statut' => 'statut'];

    public function __construct(private SourceRepository $repo, private SourceService $service, private ReferentielRepository $refs,
        private ArchiveService $archive) {}

    public function index(Request $r)
    {
        $this->authorize('viewAny', AutorisationSource::class);

        return $this->liste($r, 'sources.index', 'sources.liste', [
            'lignes' => Liste::paginer($this->repo->requete($r, $r->user()), $r, self::TRIABLES, 'date_autorisation'),
            'types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()), 'operateurs' => $this->refs->operateurs(),
        ]);
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('viewAny', AutorisationSource::class);
        $lignes = $this->repo->requete($r, $r->user())->orderByDesc('date_autorisation')->get()->map(fn ($s) => [
            $s->reference, Format::date($s->date_autorisation), $s->operateur->raison_sociale, $s->provenance, $s->type->libelle,
            (int) $s->total, (int) $s->transporte, (int) $s->restant, $s->statut->libelle(), $s->source->libelle(), $s->transports_count]);

        return $export->telecharger('Autorisations d’importation', ['Référence', 'Date', 'Opérateur', 'Provenance', 'Type', 'Autorisé',
            'Transporté', 'Restant', 'Statut', 'Source', 'Transports'], $lignes);
    }

    private function formulaire(?AutorisationSource $s)
    {
        return view('sources.fiche', [
            's' => $s, 'types' => $this->refs->types('transport', auth()->user()->idsTypesAutorises()),
            'operateurs' => $this->refs->operateurs(), 'produits' => $this->refs->produits(),
            'produitsParType' => \App\Models\TypeAutorisation::where('famille', 'transport')->with('produits')->get()
                ->mapWithKeys(fn ($t) => [$t->id => $t->produits->pluck('id')]),
        ]);
    }

    public function create()
    {
        $this->authorize('create', AutorisationSource::class);

        return $this->formulaire(null);
    }

    public function show(AutorisationSource $source, QuotaService $quota)
    {
        $this->authorize('view', $source);
        $source->load('lignes.produit', 'transports.lignes', 'transports.quittance', 'fichiers', 'quittances.transportActif', 'operateur', 'type');

        return $this->formulaire($source)->with('situation', $quota->situation($source));
    }

    public function store(SourceRequest $r)
    {
        $this->authorize('create', AutorisationSource::class);
        $s = $this->service->enregistrer(null, $r->validated(), $r->user());
        $this->joindre($r, $s);

        return $this->ok('Fiche enregistrée.', [], route('sources.show', $s));
    }

    public function update(SourceRequest $r, AutorisationSource $source)
    {
        $this->authorize('update', $source);
        $this->service->enregistrer($source, $r->validated(), $r->user());
        $this->joindre($r, $source);

        return $this->ok('Fiche enregistrée.', [], route('sources.show', $source));
    }

    private function joindre(Request $r, AutorisationSource $s): void
    {
        if ($r->hasFile('piece')) {
            $s->load('type');
            $this->archive->joindre($s, $r->file('piece'), $this->archive->dossierRelatif($s->type, $s->date_autorisation->year));
        }
    }

    public function annuler(Request $r, AutorisationSource $source)
    {
        $this->authorize('update', $source);
        $this->service->annuler($source, (string) $r->input('motif'));

        return $this->ok('Dossier annulé.');
    }
}
