<?php

namespace App\Services;

use App\Models\{AutorisationCoupe, Operateur, Transport, TransportHistorique, User};
use App\Support\Liste;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recherche globale et multicritère (second cahier, §13) : autorisations de coupe et de transport, anciens
 * transports et opérateurs, dans les types visibles par l'utilisateur.
 * Critères : texte libre (numéro, bénéficiaire, société, lieu), famille, type, année, mois, préfecture, statut.
 */
class RechercheService
{
    public const LIMITE = 25;

    public const STATUTS = ['valide' => 'Valides', 'invalide' => 'Invalidés', 'attente' => 'Décision en attente'];

    /** @return array<string,array{total:int,lignes:\Illuminate\Support\Collection}> */
    public function rechercher(array $f, User $user): array
    {
        $resultats = [];
        $famille = $f['famille'] ?? null;
        $ids = $user->idsTypesAutorises();
        if (! $famille || $famille === 'coupe') {
            $resultats['coupe'] = $this->paquet($this->coupes($f, $ids));
        }
        if (! $famille || $famille === 'transport') {
            $resultats['transport'] = $this->paquet($this->transports($f, $ids));
        }
        if ((! $famille || $famille === 'historique') && $user->can('reprise.rapport') && empty($f['type'])) {
            $resultats['historique'] = $this->paquet($this->historiques($f));
        }
        if (! $famille && ! empty($f['q']) && empty($f['type']) && empty($f['annee']) && empty($f['mois']) && empty($f['statut'])) {
            $resultats['operateur'] = $this->paquet(Operateur::where('raison_sociale', 'like', Liste::motif($f['q']))->orderBy('raison_sociale'));
        }

        return $resultats;
    }

    private function paquet(Builder $q): array
    {
        return ['total' => $q->clone()->count(), 'lignes' => $q->limit(self::LIMITE)->get()];
    }

    private function commun(Builder $q, array $f, string $colonneType, ?array $ids): Builder
    {
        return $q->whereIn('statut', ['valide', 'imprime', 'annule'])
            ->when($ids !== null, fn ($w) => $w->whereIn($colonneType, $ids))
            ->when(! empty($f['type']), fn ($w) => $w->where($colonneType, (int) $f['type']))
            ->when(! empty($f['annee']), fn ($w) => $w->where('annee', (int) $f['annee']))
            ->when(! empty($f['mois']), fn ($w) => $w->whereMonth('date_signature', (int) $f['mois']))
            ->when(($f['statut'] ?? null) === 'valide', fn ($w) => $w->where('dossier_valide', true))
            ->when(($f['statut'] ?? null) === 'invalide', fn ($w) => $w->where('dossier_valide', false))
            ->when(($f['statut'] ?? null) === 'attente', fn ($w) => $w->whereNull('dossier_valide'))
            ->orderByDesc('date_signature')->orderByDesc('id');
    }

    private function coupes(array $f, ?array $ids): Builder
    {
        $q = AutorisationCoupe::query()->with(['type', 'beneficiaire'])
            ->when(! empty($f['prefecture']), fn ($w) => $w->where('prefecture', 'like', Liste::motif($f['prefecture'])))
            ->when(! empty($f['q']), fn ($w) => $w->where(fn ($x) => $x->where('numero_complet', 'like', Liste::motif($f['q']))
                ->orWhere('lieu_dit', 'like', Liste::motif($f['q']))->orWhere('commune', 'like', Liste::motif($f['q']))
                ->orWhere('prefecture', 'like', Liste::motif($f['q']))
                ->orWhereHas('beneficiaire', fn ($o) => $o->where('raison_sociale', 'like', Liste::motif($f['q'])))));

        return $this->commun($q, $f, 'type_autorisation_id', $ids);
    }

    private function transports(array $f, ?array $ids): Builder
    {
        $q = Transport::query()->with(['type', 'operateur'])
            ->when(! empty($f['prefecture']), fn ($w) => $w->whereHas('prefectureSuivi', fn ($s) => $s->where('prefecture', 'like', Liste::motif($f['prefecture']))
                ->orWhere('intitule', 'like', Liste::motif($f['prefecture']))))
            ->when(! empty($f['q']), fn ($w) => $w->where(fn ($x) => $x->where('numero_complet', 'like', Liste::motif($f['q']))
                ->orWhere('itineraire_texte', 'like', Liste::motif($f['q']))
                ->orWhereHas('operateur', fn ($o) => $o->where('raison_sociale', 'like', Liste::motif($f['q'])))));

        return $this->commun($q, $f, 'type_transport_id', $ids);
    }

    private function historiques(array $f): Builder
    {
        return TransportHistorique::query()->where('statut', 'retenu')
            ->when(($f['statut'] ?? null) === 'valide', fn ($w) => $w->where('valide', true))
            ->when(($f['statut'] ?? null) === 'invalide', fn ($w) => $w->where('valide', false))
            ->when(($f['statut'] ?? null) === 'attente', fn ($w) => $w->whereRaw('1 = 0'))
            ->when(! empty($f['annee']), fn ($w) => $w->where('annee', (int) $f['annee']))
            ->when(! empty($f['mois']), fn ($w) => $w->whereMonth('date_signature', (int) $f['mois']))
            ->when(! empty($f['prefecture']), fn ($w) => $w->where('prefecture', 'like', Liste::motif($f['prefecture'])))
            ->when(! empty($f['q']), fn ($w) => $w->where(fn ($x) => $x->where('beneficiaire', 'like', Liste::motif($f['q']))
                ->orWhere('localite', 'like', Liste::motif($f['q']))->orWhere('numero', 'like', Liste::motif($f['q']))))
            ->orderByDesc('annee')->orderByDesc('id');
    }
}
