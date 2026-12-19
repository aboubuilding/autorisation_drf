<?php

namespace App\Http\Controllers;

use App\Http\Requests\QuittanceRequest;
use App\Models\{AutorisationSource, Quittance};
use App\Repositories\SourceRepository;
use App\Services\{ArchiveService, QuittanceService};
use App\Support\Liste;
use Illuminate\Http\Request;

class QuittanceController extends Controller
{
    public function __construct(private QuittanceService $service, private SourceRepository $repo, private ArchiveService $archive) {}

    public function index(Request $r)
    {
        $this->authorize('viewAny', AutorisationSource::class);
        $types = $r->user()->idsTypesAutorises();

        return $this->liste($r, 'quittances.index', 'quittances.liste', [
            'lignes' => Liste::paginer($this->repo->quittances($r, $r->user()), $r, ['numero' => 'numero', 'date' => 'date_quittance', 'montant' => 'montant'], 'date_quittance'),
            'sources' => AutorisationSource::where('statut', '!=', 'annulee')->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))
                ->orderByDesc('date_autorisation')->pluck('reference', 'id')->all(),
        ]);
    }

    public function store(QuittanceRequest $r)
    {
        $source = AutorisationSource::findOrFail($r->validated('autorisation_importation_id'));
        $this->authorize('update', $source);
        $this->joindre($r, $this->service->creer($source, $r->validated()));

        return $this->ok('Quittance enregistrée.');
    }

    public function update(QuittanceRequest $r, Quittance $quittance)
    {
        $this->authorize('update', $quittance->source);
        $this->authorize('update', AutorisationSource::findOrFail($r->validated('autorisation_importation_id')));
        $this->service->modifier($quittance, $r->validated());
        $this->joindre($r, $quittance);

        return $this->ok('Quittance modifiée.');
    }

    /** Joindre le scan, y compris à une quittance déjà utilisée. */
    public function piece(Request $r, Quittance $quittance)
    {
        $this->authorize('update', $quittance->source);
        $r->validate(['piece' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:15360']], [], ['piece' => 'pièce jointe']);
        $this->joindre($r, $quittance);

        return $this->ok('Scan joint.');
    }

    private function joindre(Request $r, Quittance $q): void
    {
        if ($r->hasFile('piece')) {
            $source = $q->source()->with('type')->first();
            $this->archive->joindre($q, $r->file('piece'), $this->archive->dossierRelatif($source->type, $q->date_quittance->year), 'scan');
        }
    }
}
