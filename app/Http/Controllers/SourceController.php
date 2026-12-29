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

        // Importations saisies et importations reconstituées depuis les transports du Drive, dans une seule liste
        $drive = $r->input('origine') === 'application' ? null : app(\App\Repositories\CiteeRepository::class)->importationsPourSources($r, $r->user());
        $lignes = $drive === null ? Liste::paginer($this->repo->requete($r, $r->user()), $r, self::TRIABLES, 'date_autorisation')
            : $this->avecReconstituees($r, $drive);

        return $this->liste($r, 'sources.index', 'sources.liste', [
            'lignes' => $lignes,
            'types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()), 'operateurs' => $this->refs->operateurs(),
        ]);
    }

    /** Page de la liste commune : seules les lignes affichées sont chargées (union des identifiants triés). */
    private function avecReconstituees(Request $r, \Illuminate\Database\Eloquent\Builder $drive): \Illuminate\Pagination\LengthAwarePaginator
    {
        $saisies = $r->input('origine') === 'drive' ? null : $this->repo->requete($r, $r->user())->toBase()
            ->select(\Illuminate\Support\Facades\DB::raw("'application' as origine, autorisations_source.id, autorisations_source.reference as numero, autorisations_source.date_autorisation as date_tri"));
        $citees = (clone $drive)->toBase()->select(\Illuminate\Support\Facades\DB::raw("'drive' as origine, autorisations_citees.id, autorisations_citees.numero, autorisations_citees.date_autorisation as date_tri"));
        $total = ($saisies ? (clone $saisies)->count() : 0) + (clone $citees)->count();
        $union = $saisies ? $saisies->unionAll($citees) : $citees;
        $tri = ['reference' => 'numero', 'date' => 'date_tri'][$r->string('tri')->toString()] ?? 'date_tri';
        $sens = $r->filled('tri') && $r->string('sens')->toString() !== 'desc' ? 'asc' : 'desc';
        $numero = max(1, \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage());
        $page = \Illuminate\Support\Facades\DB::query()->fromSub($union, 'u')->orderBy($tri, $sens)->orderBy('id', 'desc')->forPage($numero, 20)->get();
        $ids = $page->groupBy('origine')->map(fn ($l) => $l->pluck('id'));
        $sources = $this->repo->requete($r->duplicate([]), $r->user())->whereIn('autorisations_source.id', $ids['application'] ?? [])->get()->keyBy('id');
        $reconstituees = \App\Models\AutorisationCitee::with('type')->whereIn('id', $ids['drive'] ?? [])->get()->keyBy('id');

        return (new \Illuminate\Pagination\LengthAwarePaginator(
            $page->map(fn ($l) => $l->origine === 'drive' ? $reconstituees[$l->id] ?? null : $sources[$l->id] ?? null)->filter()->values(),
            $total, 20, $numero, ['path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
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
