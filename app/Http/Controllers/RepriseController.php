<?php

namespace App\Http\Controllers;

use App\Enums\StatutElement;
use App\Jobs\AnalyserLot;
use App\Models\{ElementImport, LotImport, Parametre};
use App\Repositories\ReferentielRepository;
use App\Services\{AuditService, ExportService};
use App\Services\Reprise\RepriseService;
use App\Support\{Format, Liste};
use Illuminate\Http\Request;

class RepriseController extends Controller
{
    public function __construct(private RepriseService $service, private ReferentielRepository $refs) {}

    public function create(Request $r)
    {
        $this->authorize('reprise.lancer');
        $dossier = $r->query('dossier');
        $dossiers = $this->service->dossiers();

        return view('reprise.create', ['dossiers' => $dossiers, 'dossier' => $dossier, 'types' => $this->refs->types(),
            'comptes' => $dossier && isset($dossiers[$dossier]) ? $this->service->compter($dossier) : null]);
    }

    public function store(Request $r)
    {
        $this->authorize('reprise.lancer');
        $data = $r->validate(['dossier' => ['required', 'string'], 'du' => ['nullable', 'date'], 'au' => ['nullable', 'date'],
            'type_probable' => ['nullable', 'exists:types_autorisation,id'], 'sauvegarde' => ['accepted'], 'action' => ['required', 'in:inventaire,pilote,complet'],
            'echantillon' => ['nullable', 'integer', 'min:1', 'max:500']], ['sauvegarde.accepted' => 'Confirmez qu’une sauvegarde du Drive existe.']);
        abort_unless(isset($this->service->dossiers()[$data['dossier']]), 422);
        $lot = $this->service->inventorier($data['dossier'], ['du' => $data['du'] ?? null, 'au' => $data['au'] ?? null,
            'type_probable' => isset($data['type_probable']) ? (int) $data['type_probable'] : null, 'copie' => true], $r->user());
        $this->executer($lot, $data['action'], $data['echantillon'] ?? 50);

        return $this->ok('Lot créé.', [], route('reprise.show', $lot));
    }

    private function executer(LotImport $lot, string $action, int $echantillon = 50): void
    {
        if ($action === 'pilote') {
            $this->service->analyser($lot, $echantillon);
        } elseif ($action === 'complet') {
            AnalyserLot::dispatch($lot->id);
        }
    }

    public function analyser(Request $r, LotImport $lot)
    {
        $this->authorize('reprise.lancer');
        abort_if(in_array($lot->statut, ['annule', 'cloture']), 422, 'Ce lot n’est plus modifiable.');
        $data = $r->validate(['action' => ['required', 'in:pilote,complet,erreurs']]);
        $data['action'] === 'erreurs' ? AnalyserLot::dispatch($lot->id, true) : $this->executer($lot, $data['action']);

        return $this->ok($data['action'] === 'pilote' ? 'Échantillon analysé.' : 'Analyse lancée en tâche de fond.');
    }

    public function index(Request $r)
    {
        $this->authorize('reprise.lancer');
        $q = LotImport::with('lanceur')->withCount(['elements as erreurs_count' => fn ($q) => $q->where('statut', 'erreur'),
            'elements as restants_count' => fn ($q) => $q->where('statut', 'a_analyser')]);

        return $this->liste($r, 'reprise.index', 'reprise.liste', ['lignes' => Liste::paginer($q, $r, ['date' => 'debut_le'], 'debut_le')]);
    }

    public function show(Request $r, LotImport $lot)
    {
        $this->authorize('reprise.lancer');

        return view('reprise.show', ['lot' => $lot, 'options' => $this->service->options($lot),
            'lignes' => $lot->elements()->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->query('statut')))->orderBy('chemin')->paginate(30)->withQueryString()]);
    }

    public function exporter(LotImport $lot, ExportService $export)
    {
        $this->authorize('reprise.lancer');

        return $export->telecharger("Lot de reprise {$lot->id}", ['Fichier', 'Statut', 'Type', 'Numéro', 'Date', 'Score', 'Anomalies', 'Message'],
            $lot->elements()->orderBy('chemin')->get()->map(fn ($e) => [$e->chemin, $e->statut->libelle(), $e->type_detecte, $e->donnees_extraites['numero'] ?? '',
                Format::date($e->donnees_extraites['date_signature'] ?? null), $e->score_confiance, implode(' ', $e->anomalies ?? []), $e->message_erreur]));
    }

    public function decider(Request $r, LotImport $lot)
    {
        $this->authorize('reprise.lancer');
        $r->validate(['valide' => ['required', 'boolean']]);
        ['appliques' => $n, 'refus' => $refus] = $this->service->deciderLot($lot, $r->boolean('valide'), $r->user());
        $choix = $r->boolean('valide') ? 'validé' : 'non validé';

        return $this->ok("Lot « $choix » : $n dossier(s) déjà repris mis à jour, les suivants le seront à la reprise."
            .($refus ? ' Refusés : '.implode(' ; ', $refus) : ''), $refus ? ['persistant' => true] : []);
    }

    public function annuler(LotImport $lot)
    {
        $this->authorize('reprise.lancer');
        if ($this->service->contientDesValides($lot) && ! auth()->user()->can('dossier.supprimer')) {
            throw new \App\Exceptions\RegleMetier('Ce lot contient des dossiers validés : seul l’administrateur peut l’annuler.');
        }
        $this->service->annuler($lot);

        return $this->ok('Lot annulé : les originaux sont conservés.');
    }

    private function fileVerification(Request $r)
    {
        return ElementImport::query()->whereHas('lot', fn ($q) => $q->where('statut', '!=', 'annule'))
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->query('statut')), fn ($q) => $q->where('statut', 'a_verifier'))
            ->when($r->filled('score_max'), fn ($q) => $q->where('score_confiance', '<=', $r->integer('score_max')))
            ->when($r->filled('anomalie'), fn ($q) => $q->where('anomalies', 'like', Liste::motif(trim(json_encode($r->query('anomalie')), '"'))))
            ->orderBy('donnees_extraites->date_signature')->orderBy('id');
    }

    public function verification(Request $r)
    {
        $this->authorize('reprise.verifier');

        return $this->liste($r, 'reprise.verification', 'reprise.verification-liste', ['lignes' => $this->fileVerification($r)->paginate(20)->withQueryString()]);
    }

    public function element(ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        $this->service->preparer($element);
        $element->refresh();
        $lu = null;
        $erreur = null;
        try {
            $lu = in_array($element->extension, ['doc', 'docx', 'docm']) ? $this->service->texte($element) : null;
        } catch (\Throwable $e) {
            $erreur = $e->getMessage();
        }

        $d = $element->donnees_extraites ?? [];
        $d += ['dossier_valide' => $element->lot->dossier_valide];
        $proposition = null;
        if ($element->statut !== StatutElement::Valide && in_array($element->extension, ['doc', 'docx', 'docm'])) {
            $proposition = $this->service->proposition($element, $d);
            $d = array_merge($d, \Illuminate\Support\Arr::only($proposition, ['numero', 'date_signature']));
        }

        return view('reprise.element', ['element' => $element, 'd' => $d, 'proposition' => $proposition, 'lu' => $lu, 'erreur' => $erreur,
            'pdf' => app(\App\Services\LibreOffice::class)->disponible(), 'types' => $this->refs->types(),
            'produits' => \App\Models\Produit::orderBy('ordre_detail')->get(),
            'essences' => \App\Models\Essence::orderBy('nom_commun')->pluck('nom_commun', 'id')->all()]);
    }

    public function document(Request $r, ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        if ($r->query('format') !== 'original' && ($pdf = $this->service->apercuPdf($element)) !== null) {
            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']);
        }

        return response($this->service->original($element), 200, ['Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="document.'.preg_replace('/\W/', '', $element->extension).'"']);
    }

    private function donnees(Request $r): array
    {
        return $r->validate(['dossier_valide' => ['nullable', 'boolean'], 'type_id' => ['nullable', 'exists:types_autorisation,id'], 'numero' => ['nullable', 'integer', 'min:1'],
            'date_signature' => ['nullable', 'date'], 'operateur' => ['nullable', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:120'],
            'date_importation' => ['nullable', 'date'], 'quittance' => ['nullable', 'string', 'max:60'], 'date_quittance' => ['nullable', 'date'],
            'itineraire' => ['nullable', 'string', 'max:2000'], 'nb_pieds' => ['nullable', 'integer', 'min:1'],
            'lignes' => ['nullable', 'array'], 'lignes.*' => ['nullable', 'integer', 'min:0'],
            'autorisees' => ['nullable', 'array'], 'autorisees.*' => ['nullable', 'integer', 'min:0'], 'total_lu' => ['nullable', 'integer', 'min:0'],
            'volume_m3' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'superficie_ha' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'essence_id' => ['nullable', 'exists:essences,id'], 'localite' => ['nullable', 'string', 'max:150'], 'lieu_dit' => ['nullable', 'string', 'max:150'],
            'commune' => ['nullable', 'string', 'max:150'], 'prefecture' => ['nullable', 'string', 'max:100'], 'region' => ['nullable', 'string', 'max:100'],
            'qualite' => ['nullable', 'string', 'max:60'], 'domicile' => ['nullable', 'string', 'max:200'], 'telephone' => ['nullable', 'string', 'max:40'],
            'sous_couvert' => ['nullable', 'string', 'max:200'], 'references' => ['nullable', 'array'],
            'references.*.nature' => ['nullable', \Illuminate\Validation\Rule::enum(\App\Enums\NatureReference::class)],
            'references.*.numero' => ['nullable', 'string', 'max:120'], 'references.*.date_reference' => ['nullable', 'date']]);
    }

    private function suivant(ElementImport $element): string
    {
        // Les documents pas encore analysés le seront à leur ouverture
        $suivant = ElementImport::whereIn('statut', ['a_verifier', 'a_analyser'])->whereKeyNot($element->id)
            ->whereHas('lot', fn ($q) => $q->whereNotIn('statut', ['annule', 'cloture']))
            ->orderByRaw("statut = 'a_analyser'")->orderBy('donnees_extraites->date_signature')->orderBy('id')->first();

        return $suivant ? route('reprise.element', $suivant) : route('reprise.verification');
    }

    public function corriger(Request $r, ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        $this->service->corriger($element, $this->donnees($r));

        return $this->ok('Corrections enregistrées.', [], route('reprise.element', $element));
    }

    public function valider(Request $r, ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        $this->service->corriger($element, $this->donnees($r));
        $r->boolean('retenir') ? $this->service->retenir($element->refresh(), $r->user()) : $this->service->valider($element->refresh(), $r->user());

        return $this->ok('Document repris.', [], $this->suivant($element));
    }

    public function rejeter(Request $r, ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        $r->validate(['motif' => ['required', 'string', 'max:500']]);
        $this->service->rejeter($element, $r->input('motif'), $r->user());

        return $this->ok('Document rejeté.', [], $this->suivant($element));
    }

    public function doublon(ElementImport $element)
    {
        $this->authorize('reprise.verifier');
        $this->service->rejeter($element, 'Doublon : une autre version est retenue.', auth()->user(), StatutElement::Doublon);

        return $this->ok('Document marqué doublon.', [], $this->suivant($element));
    }

    public function rapport(Request $r, ExportService $export)
    {
        $this->authorize('reprise.rapport');
        $rapport = $this->service->rapport();
        $entetes = ['Année', 'Type', 'Fichiers lus', 'Validés', 'Rejetés', 'Doublons', 'Anomalies'];
        if (in_array($r->query('format'), ['xlsx', 'pdf'])) {
            return $export->telecharger('Rapport de migration', $entetes, $rapport['lignes'], $r->query('format'));
        }

        return view('reprise.rapport', $rapport + ['entetes' => $entetes, 'trous' => app(\App\Services\RapprochementService::class)->trous(),
            'compteurs' => \App\Models\CompteurNumero::with('type')->orderBy('annee')->get(), 'cloture' => Parametre::valeur('reprise_cloturee'),
            'quotas' => \Illuminate\Support\Facades\DB::table('v_solde_importation as v')->join('autorisations_source as a', 'a.id', '=', 'v.autorisation_importation_id')
                ->join('produits as p', 'p.id', '=', 'v.produit_id')->where('a.source', 'importe')->select('a.reference', 'p.libelle_court', 'v.*')->orderBy('a.reference')->get()]);
    }

    public function recalculer()
    {
        $this->authorize('reprise.lancer');
        $this->service->recalculer();

        return $this->ok('Cumuls et compteurs recalculés.');
    }

    public function cloturer()
    {
        $this->authorize('reprise.lancer');
        if (ElementImport::whereIn('statut', ['a_analyser', 'analyse', 'a_verifier', 'erreur'])->whereHas('lot', fn ($q) => $q->where('statut', '!=', 'annule'))->exists()) {
            throw new \App\Exceptions\RegleMetier('Des documents restent à traiter.');
        }
        LotImport::where('statut', '!=', 'annule')->update(['statut' => 'cloture']);
        Parametre::definir('reprise_cloturee', now()->toDateTimeString(), 'taches');
        AuditService::noter('cloture_migration');

        return $this->ok('Migration clôturée.');
    }
}
