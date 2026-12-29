<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetier;
use App\Http\Requests\CoupeRequest;
use App\Models\{AutorisationCoupe, TypeAutorisation};
use App\Repositories\{DossierRepository, ReferentielRepository};
use App\Services\{CoupeService, DossierService, ExportService};
use App\Services\Document\{BalisesService, DocumentService};
use App\Support\{Format, Liste};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CoupeController extends Controller
{
    private const TRIABLES = ['numero' => 'numero_complet', 'date' => 'date_signature', 'statut' => 'statut', 'pieds' => 'nb_pieds', 'volume' => 'volume_m3'];

    public function __construct(private CoupeService $service, private DossierService $circuit, private DossierRepository $repo,
        private ReferentielRepository $refs) {}

    public function index(Request $r)
    {
        $this->authorize('viewAny', AutorisationCoupe::class);

        return $this->liste($r, 'coupes.index', 'coupes.liste', [
            'lignes' => Liste::paginer($this->repo->coupes($r, $r->user()), $r, self::TRIABLES),
            'compteurs' => $this->repo->compteursStatut($this->repo->coupes($r->duplicate(array_diff_key($r->query(), ['statut' => 1])), $r->user())),
            'types' => $this->refs->types('coupe', $r->user()->idsTypesAutorises()), 'beneficiaires' => $this->refs->operateurs(),
        ]);
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('viewAny', AutorisationCoupe::class);
        $lignes = $this->repo->coupes($r, $r->user())->orderByDesc('id')->limit(20000)->get()->map(fn ($a) => [
            $a->libelleNumero(), $a->type->libelle, Format::date($a->date_signature), $a->beneficiaire?->raison_sociale,
            $a->essences->pluck('essence.nom_commun')->implode(', '), (int) $a->nb_pieds, (float) $a->volume_m3, (float) $a->superficie_ha,
            $a->prefecture, $a->statut->libelle(), $a->source->libelle(), $a->donnees['classement'] ?? $a->type->classement]);

        return $export->telecharger('Autorisations de coupe et de dégagement', ['Numéro', 'Type', 'Signature', 'Bénéficiaire', 'Essences',
            'Pieds', 'Volume (m³)', 'Superficie (ha)', 'Préfecture', 'Statut', 'Source', 'Classement'], $lignes);
    }

    private function assistant(Request $r, ?AutorisationCoupe $a)
    {
        $ids = $r->user()->idsTypesAutorises();

        return view('coupes.assistant', [
            'a' => $a?->load('essences', 'references', 'structures'),
            'types' => TypeAutorisation::where('famille', 'coupe')->where('actif', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get(),
            'beneficiaires' => $this->refs->operateurs(), 'essences' => $this->refs->essences(), 'structures' => $this->refs->structures(),
            'origines' => AutorisationCoupe::dansPortee($r->user())->emis()->orderByDesc('valide_le')->limit(500)->pluck('numero_complet', 'id')->all(),
        ]);
    }

    public function create(Request $r)
    {
        $this->authorize('create', AutorisationCoupe::class);

        return $this->assistant($r, null);
    }

    public function edit(Request $r, AutorisationCoupe $coupe)
    {
        $this->authorize('update', $coupe);

        return $this->assistant($r, $coupe);
    }

    public function recapitulatif(CoupeRequest $r, BalisesService $balises, DocumentService $documents)
    {
        $this->authorize('create', AutorisationCoupe::class);
        DB::beginTransaction();
        try {
            $existant = $r->integer('coupe_id') ? AutorisationCoupe::findOrFail($r->integer('coupe_id')) : null;
            $existant && $this->authorize('update', $existant);
            $a = $this->service->enregistrer($existant, $r->validated(), $r->user());
            $erreurs = $this->service->erreurs($a->fresh());
            $a = $a->fresh();
            $html = view('coupes.recapitulatif', ['b' => $balises->pour($a), 'erreurs' => $erreurs, 'apercu' => $documents->html($a)])->render();
        } finally {
            DB::rollBack();
        }

        return response()->json(['success' => true, 'message' => '', 'errors' => (object) [], 'data' => ['html' => $html, 'erreurs' => count($erreurs)]]);
    }

    public function store(CoupeRequest $r)
    {
        $this->authorize('create', AutorisationCoupe::class);

        return $this->terminer($r, null);
    }

    public function update(CoupeRequest $r, AutorisationCoupe $coupe)
    {
        $this->authorize('update', $coupe);

        return $this->terminer($r, $coupe);
    }

    private function terminer(CoupeRequest $r, ?AutorisationCoupe $a)
    {
        $a = $this->service->enregistrer($a, $r->validated(), $r->user());
        $suite = $r->input('suite', 'brouillon');
        try {
            if ($suite === 'valider') {
                $this->authorize('etablir', $a->refresh());
                abort_unless($r->user()->can('dossier.decider'), 403);
                $this->circuit->etablir($a, $r->user());
                $this->circuit->decider($a->refresh(), true);

                return $this->ok("Autorisation {$a->numero_complet} enregistrée et validée.", [], route('coupes.show', $a));
            }
            if ($suite === 'imprimer') {
                $this->authorize('etablir', $a->refresh());
                $this->circuit->etablir($a, $r->user());

                return $this->ok("Autorisation {$a->numero_complet} établie.", [], route('coupes.show', $a).'?imprimer=1');
            }
        } catch (RegleMetier $e) {
            session()->flash('erreur', 'Enregistré en brouillon. '.implode(' ', $e->erreurs ?: [$e->getMessage()]));

            return response()->json(['success' => true, 'message' => '', 'errors' => (object) [], 'data' => ['redirect' => route('coupes.show', $a)]]);
        }

        return $this->ok('Brouillon enregistré.', [], route('coupes.show', $a));
    }

    public function show(AutorisationCoupe $coupe)
    {
        $this->authorize('view', $coupe);
        $coupe->load('type', 'beneficiaire', 'essences.essence', 'references', 'origine', 'fichiers', 'signataire', 'createur', 'validateur', 'annulateur');

        // Autorisations de transport du Drive liées (autorisations citées rattachées à cet acte), les plus anciennes d'abord
        $citations = $coupe->citations()->with(['transports' => fn ($q) => $q->where('transports_historiques.statut', 'retenu')
            ->orderByRaw('COALESCE(transports_historiques.date_signature, transports_historiques.date_reference)')->orderBy('transports_historiques.id')])->get();

        return view('dossiers.show', ['d' => $coupe, 'cumuls' => null, 'citations' => $citations,
            'erreurs' => $coupe->estModifiable() ? $this->service->erreurs($coupe) : [],
            'historique' => $this->circuit->historique($coupe), 'chaine' => $this->chaine($coupe->racine())]);
    }

    public function renouvellements(Request $r)
    {
        $this->authorize('viewAny', AutorisationCoupe::class);
        $lignes = AutorisationCoupe::dansPortee($r->user())->with('beneficiaire', 'type')->whereNull('autorisation_origine_id')->whereNotNull('numero_seq')
            ->when($r->filled('numero'), fn ($q) => $q->where('numero_complet', 'like', Liste::motif($r->query('numero'))))
            ->orderByDesc('valide_le')->paginate(15)->withQueryString();

        return $this->liste($r, 'coupes.renouvellements', 'coupes.renouvellements-liste', [
            'lignes' => $lignes, 'chaines' => $lignes->getCollection()->mapWithKeys(fn ($a) => [$a->id => $this->chaine($a)])]);
    }

    /** Autorisation d'origine et tous ses renouvellements (RG23). */
    private function chaine(AutorisationCoupe $racine): \Illuminate\Support\Collection
    {
        $chaine = collect([$racine]);
        $niveau = [$racine->id];
        while ($niveau) {
            $suivants = AutorisationCoupe::whereIn('autorisation_origine_id', $niveau)->whereNotIn('id', $chaine->pluck('id'))->orderBy('id')->get();
            $chaine = $chaine->concat($suivants);
            $niveau = $suivants->pluck('id')->all();
        }

        return $chaine;
    }

    public function renouveler(AutorisationCoupe $coupe)
    {
        $this->authorize('view', $coupe);
        abort_unless(auth()->user()->can('brouillon.gerer'), 403);
        $n = $this->service->renouveler($coupe, auth()->user());

        return $this->ok('Renouvellement créé en brouillon.', [], auth()->user()->can('update', $n) ? route('coupes.edit', $n) : route('coupes.show', $n));
    }
}
