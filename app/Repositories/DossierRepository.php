<?php

namespace App\Repositories;

use App\Enums\StatutDossier;
use App\Models\{AutorisationCoupe, Transport, User};
use App\Support\Liste;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Requêtes communes aux transports et aux autorisations de coupe. */
class DossierRepository
{
    public function modele(string $famille): string
    {
        return $famille === 'coupe' ? AutorisationCoupe::class : Transport::class;
    }

    public function transports(Request $r, User $user): Builder
    {
        return $this->communs(Transport::query()->with('type', 'operateur', 'dossierSource', 'lignes.produit'), $r, $user)
            ->when($r->filled('operateur'), fn ($q) => $q->where('operateur_id', $r->input('operateur')))
            ->when($r->filled('importation'), fn ($q) => $q->whereHas('dossierSource', fn ($s) => $s->where('reference', 'like', Liste::motif($r->input('importation')))))
            ->when($r->filled('produit'), fn ($q) => $q->whereHas('lignes', fn ($l) => $l->where('produit_id', $r->input('produit'))->where('quantite', '>', 0)))
            ->when($r->filled('itineraire'), fn ($q) => $q->where('itineraire_id', $r->input('itineraire')));
    }

    public function coupes(Request $r, User $user): Builder
    {
        return $this->communs(AutorisationCoupe::query()->with('type', 'beneficiaire', 'essences.essence'), $r, $user)
            ->when($r->filled('beneficiaire'), fn ($q) => $q->where('beneficiaire_id', $r->input('beneficiaire')))
            ->when($r->filled('prefecture'), fn ($q) => $q->where('prefecture', 'like', Liste::motif($r->input('prefecture'))));
    }

    private function communs(Builder $q, Request $r, User $user): Builder
    {
        $colonne = $q->getModel()::COLONNE_TYPE;

        return $q->dansPortee($user)
            ->when($r->filled('type'), fn ($q) => $q->where($colonne, $r->input('type')))
            ->when($r->filled('annee'), fn ($q) => $q->where(fn ($w) => $w->where('annee', (int) $r->input('annee'))->orWhere(fn ($x) => $x->whereNull('annee')->whereYear('created_at', (int) $r->input('annee')))))
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->input('statut')))
            ->when($r->filled('source'), fn ($q) => $q->where('source', $r->input('source')))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date_signature', '>=', $r->date('du')))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date_signature', '<=', $r->date('au')))
            ->when($r->boolean('expirees'), fn ($q) => $q->emis()->whereDate('date_expiration', '<', today()))
            ->when($r->filled('numero'), fn ($q) => $q->where('numero_complet', 'like', Liste::motif($r->input('numero'))));
    }

    public function compteursStatut(Builder $requete): array
    {
        $comptes = $requete->reorder()->setEagerLoads([])->toBase()->selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut');

        return collect(StatutDossier::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($comptes[$s->value] ?? 0)])->all();
    }

    /** File des dossiers à vérifier et à valider, les deux familles réunies. */
    public function fileValidation(User $user, ?string $famille = null)
    {
        $liste = collect();
        foreach (['transport' => Transport::class, 'coupe' => AutorisationCoupe::class] as $f => $classe) {
            if ($famille && $famille !== $f) {
                continue;
            }
            $liste = $liste->concat($classe::dansPortee($user)->with('type')
                ->where(fn ($q) => $q->where('statut', 'a_verifier')
                    ->orWhere(fn ($w) => $w->where('statut', 'brouillon')->whereHas('type', fn ($t) => $t->where('niveaux_validation', 1))))
                ->orderBy('updated_at')->get());
        }

        return $liste;
    }
}
