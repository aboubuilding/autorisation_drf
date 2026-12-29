<?php

namespace App\Http\Controllers;

use App\Models\AutorisationCitee;
use App\Repositories\{CiteeRepository, ReferentielRepository};
use App\Services\ExportService;
use App\Support\{Format, Liste};
use Illuminate\Http\Request;

/** Autorisations de coupe et d'importation citées par les transports du Drive : suivi de leur quota. */
class CiteeController extends Controller
{
    private const TRIABLES = ['numero' => 'numero', 'date' => 'date_autorisation', 'transports' => 'nb_transports', 'restant' => 'quantite_restante'];

    public function __construct(private CiteeRepository $repo, private ReferentielRepository $refs) {}

    public function index(Request $r)
    {
        $this->authorize('consulter');
        $nature = in_array($r->input('nature'), ['coupe', 'importation'], true) ? $r->input('nature') : 'coupe';
        $base = $this->repo->requete($r, $r->user(), $nature);

        return $this->liste($r, 'citees.index', 'citees.liste', [
            'nature' => $nature,
            'lignes' => Liste::paginer(clone $base, $r, self::TRIABLES, 'date_autorisation'),
            'compteurs' => (clone $base)->reorder()->toBase()->groupBy('statut_quota')->selectRaw('statut_quota, COUNT(*) n')->pluck('n', 'statut_quota'),
            'types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()),
            'annees' => AutorisationCitee::where('nature', $nature)->whereNotNull('annee')->distinct()->orderByDesc('annee')->pluck('annee', 'annee'),
        ]);
    }

    public function show(Request $r, AutorisationCitee $citee)
    {
        $this->authorize('consulter');
        $types = $r->user()->idsTypesAutorises();
        abort_if($types !== null && $citee->type_transport_id && ! in_array($citee->type_transport_id, $types), 403);
        $citee->load('type', 'coupe.type', 'coupe.beneficiaire');
        $transports = $citee->transports()->where('transports_historiques.statut', 'retenu')->with('type')
            ->orderByRaw('COALESCE(transports_historiques.date_signature, transports_historiques.date_reference) IS NULL, COALESCE(transports_historiques.date_signature, transports_historiques.date_reference)')
            ->orderBy('transports_historiques.id')->get();

        return view('citees.show', ['citee' => $citee, 'transports' => $transports]);
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('consulter');
        $nature = in_array($r->input('nature'), ['coupe', 'importation'], true) ? $r->input('nature') : 'coupe';
        $lignes = $this->repo->requete($r, $r->user(), $nature)->orderByDesc('date_autorisation')->limit(20000)->get()->map(fn ($c) => [
            $c->libelleNumero(), Format::date($c->date_autorisation), $c->beneficiaire, $c->type?->libelle, $c->quantite_autorisee, $c->quantite_transportee,
            $c->quantite_restante, $c->libelleQuota(), $c->nb_transports, collect($c->quittances ?? [])->pluck('numero')->implode(', '),
            $c->coupe ? 'Oui' : 'Non']);

        return $export->telecharger(AutorisationCitee::NATURES[$nature].' — suivi des quotas', ['Numéro', 'Date', 'Bénéficiaire', 'Type de transport',
            'Autorisé', 'Transporté', 'Restant', 'Quota', 'Transports', 'Quittances', 'Acte dans l’application'], $lignes);
    }
}
