<?php

namespace App\Http\Controllers;

use App\Enums\StatutEntrant;
use App\Http\Requests\RegularisationRequest;
use App\Models\{AutorisationSource, DocumentEntrant, Transport};
use App\Services\{ArchiveService, DepotService};
use App\Support\Liste;
use Illuminate\Http\Request;

class DepotController extends Controller
{
    public function __construct(private DepotService $service, private ArchiveService $archive) {}

    public function index(Request $r)
    {
        $this->authorize('depot.traiter');
        // Actualisation au lancement, au clic et à intervalle régulier
        $erreur = null;
        try {
            $this->service->scanner();
        } catch (\Throwable $e) {
            report($e);
            $erreur = 'La boîte de dépôt est inaccessible.';
        }
        $q = DocumentEntrant::query()->with('traitePar')
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->query('statut')), fn ($q) => $q->whereIn('statut', ['nouveau', 'en_traitement', 'doublon'])->whereNull('traite_le'))
            ->when($r->filled('q'), fn ($q) => $q->where('nom_fichier', 'like', Liste::motif($r->query('q'))));

        return $this->liste($r, 'depot.index', 'depot.liste', [
            'lignes' => Liste::paginer($q, $r, ['nom' => 'nom_fichier', 'date' => 'depose_le', 'taille' => 'taille'], 'depose_le'),
            'attente' => DocumentEntrant::whereIn('statut', ['nouveau', 'en_traitement'])->count(), 'erreur' => $erreur,
        ]);
    }

    public function apercu(DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        abort_unless($this->archive->disque()->exists($document->chemin_source), 404);
        $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        abort_unless(isset($types[$document->extension]), 404);

        return response($this->archive->disque()->get($document->chemin_source), 200, ['Content-Type' => $types[$document->extension],
            'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function traiter(DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        $this->service->ouvrir($document);
        $ids = auth()->user()->idsTypesAutorises();
        $sources = AutorisationSource::with('operateur')->where('statut', '!=', 'annulee')->when($ids !== null, fn ($q) => $q->whereIn('type_transport_id', $ids))->orderByDesc('date_autorisation')->get();

        return view('depot.traiter', ['doc' => $document->refresh(), 'sources' => $sources,
            'transports' => Transport::dansPortee(auth()->user())->emis()->orderByDesc('valide_le')->limit(500)->pluck('numero_complet', 'id')->all()]);
    }

    public function joindre(Request $r, DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        $data = $r->validate(['cible' => ['required', 'in:source,transport'], 'source_id' => ['required_if:cible,source', 'nullable', 'exists:autorisations_source,id'],
            'transport_id' => ['required_if:cible,transport', 'nullable', 'exists:transports,id']], [], ['source_id' => 'importation', 'transport_id' => 'transport']);
        $cible = $data['cible'] === 'source' ? AutorisationSource::with('type')->findOrFail($data['source_id']) : Transport::with('type')->findOrFail($data['transport_id']);
        abort_unless($r->user()->peutVoirType($cible->type->id), 403);
        $this->service->joindre($document, $cible, $r->user());

        return $this->ok('Document rattaché et rangé.', [], route('depot.index'));
    }

    public function regulariser(RegularisationRequest $r, DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        $t = $this->service->regulariser($document, $r->validated(), $r->user());

        return $this->ok("Autorisation {$t->numero_complet} régularisée.", [], route('transports.show', $t));
    }

    public function rejeter(Request $r, DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        $r->validate(['motif' => ['required', 'string', 'max:500']]);
        $this->service->rejeter($document, $r->input('motif'), $r->user());

        return $this->ok('Document rejeté.', [], route('depot.index'));
    }

    public function doublon(DocumentEntrant $document)
    {
        $this->authorize('depot.traiter');
        $this->service->rejeter($document, 'Doublon', auth()->user(), StatutEntrant::Doublon);

        return $this->ok('Document marqué doublon.', [], route('depot.index'));
    }
}
