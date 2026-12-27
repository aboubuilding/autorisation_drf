<?php

namespace App\Http\Controllers;

use App\Models\{AutorisationSource, Essence, Itineraire, StructureSuivi, TypeAutorisation};
use App\Exceptions\RegleMetier;
use App\Services\{DossierService, SaisieMasseService};
use Illuminate\Http\Request;

/** Plusieurs autorisations d'un même type saisies sur un seul écran, créées en brouillon. */
class SaisieMasseController extends Controller
{
    public function __construct(private SaisieMasseService $service, private DossierService $dossiers) {}

    public function create(Request $r)
    {
        $this->authorize('brouillon.gerer');
        // null : aucun périmètre restreint
        $ids = $r->user()->idsTypesAutorises();
        $famille = in_array($r->query('famille'), ['coupe', 'transport'], true) ? $r->query('famille') : null;
        $types = TypeAutorisation::where('actif', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($famille, fn ($q) => $q->where('famille', $famille))->orderBy('id')->get();
        $type = $types->firstWhere('id', $r->integer('type'));
        $famille ??= $type?->famille->value;

        return view('masse.create', [
            'types' => $types, 'type' => $type, 'famille' => $famille,
            'sources' => $type?->famille->value === 'transport'
                ? AutorisationSource::with('operateur')->where('type_transport_id', $type->id)->where('statut', 'ouverte')->get() : collect(),
            'produits' => $type ? $type->produits()->get() : collect(),
            'essences' => Essence::orderBy('nom_commun')->pluck('nom_commun', 'id')->all(),
            'itineraires' => Itineraire::where('actif', true)->orderBy('libelle')->pluck('libelle', 'id')->all(),
            'prefectures' => StructureSuivi::where('nature', 'direction_prefectorale')->orderBy('intitule')->pluck('intitule', 'id')->all(),
        ]);
    }

    public function store(Request $r)
    {
        $this->authorize('brouillon.gerer');
        $data = $r->validate([
            'type_id' => ['required', 'exists:types_autorisation,id'],
            'autorisation_importation_id' => ['nullable', 'exists:autorisations_source,id'],
            'itineraire_id' => ['nullable', 'exists:itineraires,id'], 'prefecture_suivi_id' => ['nullable', 'exists:structures_suivi,id'],
            'essence_id' => ['nullable', 'exists:essences,id'],
            'lignes' => ['required', 'array', 'max:100'],
            'lignes.*.nom' => ['nullable', 'string', 'max:200'], 'lignes.*.civilite' => ['nullable', 'in:Monsieur,Madame'],
            'lignes.*.telephone' => ['nullable', 'string', 'max:40'], 'lignes.*.domicile' => ['nullable', 'string', 'max:200'],
            'lignes.*.date_demande' => ['nullable', 'date'], 'lignes.*.nb_pieds' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'lignes.*.volume_m3' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'lignes.*.superficie_ha' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'lignes.*.lieu_dit' => ['nullable', 'string', 'max:150'], 'lignes.*.commune' => ['nullable', 'string', 'max:150'],
            'lignes.*.prefecture' => ['nullable', 'string', 'max:100'], 'lignes.*.region' => ['nullable', 'string', 'max:100'],
            'lignes.*.quittance_numero' => ['nullable', 'string', 'max:60', 'distinct', 'unique:quittances,numero'],
            'lignes.*.quittance_date' => ['nullable', 'date', 'before_or_equal:today'], 'lignes.*.vehicule' => ['nullable', 'string', 'max:200'],
            'lignes.*.quantites' => ['nullable', 'array'], 'lignes.*.quantites.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [], ['lignes.*.quittance_numero' => 'numéro de quittance', 'lignes.*.quittance_date' => 'date de quittance']);

        $type = TypeAutorisation::findOrFail($data['type_id']);
        $crees = $this->service->creer($type, $data, $r->user());
        $n = count($crees);
        $valider = $r->input('suite') === 'valider';
        abort_if($valider && ! $r->user()->can('dossier.decider'), 403);
        if (! $valider && $r->input('suite') !== 'etablir') {
            return $this->ok("$n brouillon(s) créé(s).", [], route($type->famille->value === 'coupe' ? 'coupes.index' : 'transports.index', ['statut' => 'brouillon']));
        }
        // Chaque document est établi à part : un refus laisse le brouillon, sans annuler les autres
        $refus = [];
        foreach ($crees as $i => $d) {
            try {
                $this->dossiers->etablir($d, $r->user());
                if ($valider) {
                    $this->dossiers->decider($d->refresh(), true);
                }
            } catch (RegleMetier $e) {
                $refus[] = 'Ligne '.($i + 1).' : '.implode(' ', $e->erreurs ?: [$e->getMessage()]);
            }
        }
        if ($refus) {
            session()->flash('erreur', count($refus).' document(s) resté(s) en brouillon. '.implode(' ', $refus));
        }

        return $this->ok(($n - count($refus)).($valider ? ' autorisation(s) enregistrée(s) et validée(s).' : ' autorisation(s) établie(s), à imprimer.'), [], route('impressions.index', ['famille' => $type->famille->value]));
    }
}
