<?php

namespace App\Repositories;

use App\Models\{AutorisationCitee, User};
use App\Support\Liste;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Autorisations de coupe et d'importation reconstituées depuis les transports du Drive : filtres des listes. */
class CiteeRepository
{
    /** Statut des importations saisies → statuts de quota des importations reconstituées. */
    public const STATUTS_SOURCE = ['ouverte' => ['non_atteint', 'inconnu'], 'soldee' => ['atteint', 'depasse'], 'annulee' => []];

    public function requete(Request $r, User $user, ?string $nature = null): Builder
    {
        $nature ??= $r->input('nature');

        return AutorisationCitee::query()->dansPortee($user)->with('type', 'coupe.type')
            ->when(in_array($nature, ['coupe', 'importation'], true), fn ($q) => $q->where('nature', $nature))
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('numero', 'like', Liste::motif($r->input('q')))
                ->orWhere('beneficiaire', 'like', Liste::motif($r->input('q')))))
            ->when($r->filled('annee'), fn ($q) => $q->where('annee', (int) $r->input('annee')))
            ->when($r->filled('quota'), fn ($q) => $q->where('statut_quota', $r->input('quota')))
            ->when($r->filled('type'), fn ($q) => $q->where('type_transport_id', $r->input('type')))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date_autorisation', '>=', $r->date('du')))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date_autorisation', '<=', $r->date('au')))
            ->when($r->input('rattachee') === '1', fn ($q) => $q->whereNotNull('autorisation_coupe_id'))
            ->when($r->input('rattachee') === '0', fn ($q) => $q->whereNull('autorisation_coupe_id'));
    }

    /**
     * Importations reconstituées pour la liste des autorisations d'importation, avec les filtres de cette liste
     * (référence, opérateur, statut) ; null quand un filtre ne peut pas s'y appliquer.
     */
    public function importationsPourSources(Request $r, User $user): ?Builder
    {
        $statut = $r->input('statut');
        if ($r->filled('statut') && empty(self::STATUTS_SOURCE[$statut] ?? [])) {
            return null;
        }

        return $this->requete($r->duplicate(array_intersect_key($r->query(), array_flip(['q', 'type', 'du', 'au']))), $user, 'importation')
            ->when($r->filled('statut'), fn ($q) => $q->whereIn('statut_quota', self::STATUTS_SOURCE[$statut]))
            ->when($r->filled('operateur'), fn ($q) => $q->where('beneficiaire', DossierRepository::nomOperateur((string) $r->input('operateur'))));
    }
}
