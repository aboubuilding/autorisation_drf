<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetier;
use App\Http\Requests\TransportRequest;
use App\Models\{AutorisationSource, Itineraire, Transport, TypeAutorisation};
use App\Repositories\{DossierRepository, ReferentielRepository};
use App\Services\{DossierService, ExportService, QuotaService, TransportService};
use App\Services\Document\{BalisesService, DocumentService};
use App\Support\{Format, Liste};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransportController extends Controller
{
    private const TRIABLES = ['numero' => 'numero_complet', 'date' => 'date_signature', 'statut' => 'statut', 'expiration' => 'date_expiration'];

    public function __construct(private TransportService $service, private DossierService $circuit, private DossierRepository $repo,
        private ReferentielRepository $refs, private QuotaService $quota) {}

    public function index(Request $r)
    {
        $this->authorize('viewAny', Transport::class);

        return $this->liste($r, 'transports.index', 'transports.liste', [
            // Actes saisis dans l'application et actes lus dans le Drive, dans une seule liste
            'lignes' => $this->repo->transportsEtDrive($r, $r->user()),
            'compteurs' => $this->repo->compteursStatut($this->repo->transports($r->duplicate(array_diff_key($r->query(), ['statut' => 1])), $r->user())),
            'drive' => $this->repo->transportsDrive($r->duplicate(array_diff_key($r->query(), ['statut' => 1])), $r->user())?->count() ?? 0,
            'types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()),
            'operateurChoisi' => $r->filled('operateur') ? DossierRepository::nomOperateur($r->input('operateur')) : null,
        ]);
    }

    /** Opérateurs proposés par le filtre de la liste (Select2) : opérateurs enregistrés et noms lus dans le Drive. */
    public function operateurs(Request $r)
    {
        $this->authorize('viewAny', Transport::class);

        return response()->json(['results' => $this->repo->rechercheOperateurs(trim((string) $r->query('q')), $r->user())]);
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('viewAny', Transport::class);
        $lignes = $this->repo->transports($r, $r->user())->orderByDesc('id')->limit(20000)->get()->map(fn ($t) => [
            $t->libelleNumero(), $t->type->libelle, Format::date($t->date_signature), $t->operateur?->raison_sociale, $t->dossierSource?->reference,
            $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', '),
            $t->statut->libelle(), Format::date($t->date_expiration), $t->source->libelle()]);

        return $export->telecharger('Autorisations de transport', ['Numéro', 'Type', 'Signature', 'Opérateur', 'Importation', 'Produits', 'Statut', 'Expiration', 'Source'], $lignes);
    }

    private function assistant(Request $r, ?Transport $t)
    {
        $types = TypeAutorisation::where('famille', 'transport')->where('actif', true)
            ->when($r->user()->idsTypesAutorises() !== null, fn ($q) => $q->whereIn('id', $r->user()->idsTypesAutorises()))->orderBy('libelle')->get();
        $sourceId = $t?->autorisation_importation_id ?? $r->query('source');
        $sources = AutorisationSource::with('operateur')->whereIn('type_transport_id', $types->pluck('id'))
            ->where(fn ($q) => $q->where('statut', 'ouverte')->orWhere('id', $sourceId))->orderByDesc('date_autorisation')->get();

        return view('transports.assistant', [
            't' => $t?->load('lignes', 'references', 'structures.structure'), 'types' => $types, 'sources' => $sources, 'sourceId' => $sourceId,
            'itineraires' => Itineraire::where('actif', true)->orderBy('libelle')->get(),
            'prefectures' => $this->refs->structures('direction_prefectorale'), 'structures' => $this->refs->structures(),
        ]);
    }

    public function create(Request $r)
    {
        $this->authorize('create', Transport::class);

        return $this->assistant($r, null);
    }

    public function edit(Request $r, Transport $transport)
    {
        $this->authorize('update', $transport);

        return $this->assistant($r, $transport);
    }

    /** Étapes 1 à 3 : jauges, quittances libres et lignes de l'importation choisie. */
    public function source(Request $r, AutorisationSource $source)
    {
        $this->authorize('view', $source);
        $exclu = $r->integer('transport') ?: null;
        $situation = $this->quota->situation($source, $exclu);

        return response()->json(['success' => true, 'message' => '', 'errors' => (object) [], 'data' => [
            'operateur' => $source->operateur->raison_sociale, 'type' => $source->type_transport_id,
            'jauges' => view('quotas.jauges', compact('situation'))->render(),
            'lignes' => $situation->map(fn ($s, $id) => ['id' => $id, 'produit' => $s['produit']->libelle_court,
                'total' => $s['total'], 'deja' => $s['deja'], 'restant' => $s['restant']])->values(),
            'quittances' => $source->quittances()->with('transportActif')->get()
                ->filter(fn ($q) => ! $q->transportActif || $q->transportActif->id === $exclu)
                ->map(fn ($q) => ['id' => $q->id, 'libelle' => $q->numero.' du '.Format::date($q->date_quittance)])->values(),
        ]]);
    }

    /** Étape 5 : texte généré, cumuls, aperçu et erreurs, sans rien enregistrer. */
    public function recapitulatif(TransportRequest $r, BalisesService $balises, DocumentService $documents)
    {
        $this->authorize('create', Transport::class);
        DB::beginTransaction();
        try {
            $existant = $r->integer('transport_id') ? Transport::findOrFail($r->integer('transport_id')) : null;
            $existant && $this->authorize('update', $existant);
            $t = $this->service->enregistrer($existant, $r->validated(), $r->user());
            $erreurs = $this->service->erreurs($t->fresh());
            $t = $t->fresh();
            $html = view('transports.recapitulatif', ['b' => $balises->pour($t), 'cumuls' => $this->quota->cumuls($t),
                'erreurs' => $erreurs, 'apercu' => $documents->html($t)])->render();
        } finally {
            DB::rollBack();
        }

        return response()->json(['success' => true, 'message' => '', 'errors' => (object) [], 'data' => ['html' => $html, 'erreurs' => count($erreurs)]]);
    }

    public function store(TransportRequest $r)
    {
        $this->authorize('create', Transport::class);

        return $this->terminer($r, null);
    }

    public function update(TransportRequest $r, Transport $transport)
    {
        $this->authorize('update', $transport);

        return $this->terminer($r, $transport);
    }

    private function terminer(TransportRequest $r, ?Transport $t)
    {
        $t = $this->service->enregistrer($t, $r->validated(), $r->user());
        $suite = $r->input('suite', 'brouillon');
        try {
            if ($suite === 'valider') {
                $this->authorize('etablir', $t->refresh());
                abort_unless($r->user()->can('dossier.decider'), 403);
                $this->circuit->etablir($t, $r->user());
                $this->circuit->decider($t->refresh(), true);

                return $this->ok("Autorisation {$t->numero_complet} enregistrée et validée.", [], route('transports.show', $t));
            }
            if ($suite === 'imprimer') {
                $this->authorize('etablir', $t->refresh());
                $this->circuit->etablir($t, $r->user());

                return $this->ok("Autorisation {$t->numero_complet} établie.", [], route('transports.show', $t).'?imprimer=1');
            }
        } catch (RegleMetier $e) {
            // La saisie est conservée en brouillon ; les erreurs sont affichées sur la fiche
            session()->flash('erreur', 'Enregistré en brouillon. '.implode(' ', $e->erreurs ?: [$e->getMessage()]));

            return response()->json(['success' => true, 'message' => '', 'errors' => (object) [], 'data' => ['redirect' => route('transports.show', $t)]]);
        }

        return $this->ok('Brouillon enregistré.', [], route('transports.show', $t));
    }

    public function show(Transport $transport)
    {
        $this->authorize('view', $transport);
        $transport->load('type', 'operateur', 'dossierSource', 'quittance', 'lignes.produit', 'fichiers', 'signataire', 'createur', 'validateur', 'annulateur');

        return view('dossiers.show', ['d' => $transport, 'cumuls' => $this->quota->cumuls($transport),
            'erreurs' => $transport->estModifiable() ? $this->service->erreurs($transport) : [],
            'historique' => $this->circuit->historique($transport)]);
    }

    public function dupliquer(Transport $transport)
    {
        $this->authorize('view', $transport);
        $this->authorize('create', Transport::class);
        $n = $this->service->dupliquer($transport, auth()->user());

        return $this->ok('Brouillon créé.', [], route('transports.edit', $n));
    }
}
