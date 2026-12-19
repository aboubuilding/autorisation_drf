<?php

namespace App\Repositories;

use App\Models\{Essence, Itineraire, Operateur, Poste, Produit, Signataire, StructureSuivi, TypeAutorisation};
use App\Support\{Liste, Format};
use Illuminate\Http\Request;

/** Listes et options des référentiels. */
class ReferentielRepository
{
    public function liste(array $def, Request $request)
    {
        $q = $def['modele']::query()->with($def['avec'] ?? [])->withCount($def['compte'] ?? []);
        if ($request->filled('q')) {
            $q->where(function ($w) use ($def, $request) {
                foreach ($def['recherche'] as $col) {
                    $w->orWhere($col, 'like', Liste::motif($request->input('q')));
                }
            });
        }
        foreach ($def['filtres'] ?? [] as $nom => $f) {
            if ($request->filled($nom)) {
                $q->where($nom, $request->input($nom));
            }
        }

        return Liste::paginer($q, $request, $def['triables'] ?? [], $def['defaut'] ?? 'id', $def['sens'] ?? 'asc');
    }

    public function types(?string $famille = null, ?array $ids = null): array
    {
        return TypeAutorisation::when($famille, fn ($q) => $q->where('famille', $famille))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('libelle')->pluck('libelle', 'id')->all();
    }

    public function operateurs(): array
    {
        return Operateur::where('actif', true)->orderBy('raison_sociale')->pluck('raison_sociale', 'id')->all();
    }

    public function produits(): array
    {
        return Produit::where('actif', true)->orderBy('ordre_detail')->pluck('libelle_court', 'id')->all();
    }

    public function itineraires(): array
    {
        return Itineraire::where('actif', true)->orderBy('libelle')->pluck('libelle', 'id')->all();
    }

    public function essences(): array
    {
        return Essence::where('actif', true)->orderBy('nom_scientifique')->get()
            ->mapWithKeys(fn ($e) => [$e->id => "{$e->nom_commun} ({$e->nom_scientifique})"])->all();
    }

    public function structures(?string $nature = null): array
    {
        return StructureSuivi::where('actif', true)->when($nature, fn ($q) => $q->where('nature', $nature))
            ->orderBy('nature')->orderBy('intitule')->pluck('intitule', 'id')->all();
    }

    public function postes(): array
    {
        return Poste::where('actif', true)->orderBy('code')->pluck('nom', 'id')->all();
    }

    public function signataire(): ?Signataire
    {
        return Signataire::enVigueur();
    }
}
