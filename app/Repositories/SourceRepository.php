<?php

namespace App\Repositories;

use App\Models\{AutorisationSource, Quittance, User};
use App\Services\QuotaService;
use App\Support\Liste;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SourceRepository
{
    public function __construct(private QuotaService $quota) {}

    public function requete(Request $r, User $user): Builder
    {
        $types = $user->idsTypesAutorises();
        $somme = fn (string $col) => DB::table('v_solde_importation')->selectRaw("COALESCE(SUM($col),0)")
            ->whereColumn('v_solde_importation.autorisation_importation_id', 'autorisations_source.id');

        return AutorisationSource::query()->select('autorisations_source.*')
            ->addSelect(['total' => $somme('quantite_autorisee'), 'transporte' => $somme('quantite_transportee'), 'restant' => $somme('restant')])
            ->with('type', 'operateur')->withCount(['transports' => fn ($q) => $q->emis()])
            ->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))
            ->when($r->filled('type'), fn ($q) => $q->where('type_transport_id', $r->input('type')))
            ->when($r->filled('operateur'), fn ($q) => $q->where('operateur_id', $r->input('operateur')))
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->input('statut')))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date_autorisation', '>=', $r->date('du')))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date_autorisation', '<=', $r->date('au')))
            ->when($r->filled('q'), fn ($q) => $q->where('reference', 'like', Liste::motif($r->input('q'))));
    }

    /** Importations ouvertes pour le suivi des quotas. */
    public function ouvertes(Request $r, User $user): Builder
    {
        $q = $this->requete($r->duplicate(array_diff_key($r->query(), ['statut' => 1])), $user)->where('statut', 'ouverte')
            ->with('lignes.produit', 'transports.lignes.produit');
        if ($r->boolean('alerte')) {
            [$sql, $liaisons] = $this->quota->conditionAlerte();
            $q->whereIn('autorisations_source.id', DB::table('v_solde_importation')->select('autorisation_importation_id')->whereRaw($sql, $liaisons));
        }

        return $q;
    }

    public function quittances(Request $r, User $user): Builder
    {
        $types = $user->idsTypesAutorises();

        return Quittance::query()->with('source.type', 'transportActif', 'fichiers')
            ->when($types !== null, fn ($q) => $q->whereHas('source', fn ($s) => $s->whereIn('type_transport_id', $types)))
            ->when($r->filled('numero'), fn ($q) => $q->where('numero', 'like', Liste::motif($r->input('numero'))))
            ->when($r->input('usage') === 'libre', fn ($q) => $q->doesntHave('transportActif'))
            ->when($r->input('usage') === 'utilisee', fn ($q) => $q->has('transportActif'));
    }
}
