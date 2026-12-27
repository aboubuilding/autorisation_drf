@extends('layouts.app')
@section('titre', match ($famille) { 'coupe' => 'Saisie en masse — autorisations de coupe', 'transport' => 'Saisie en masse — autorisations de transport', default => 'Saisie en masse' })
@section('icone', 'fa-layer-group')
@section('fil', match ($famille) { 'coupe' => 'Autorisations de coupe', 'transport' => 'Autorisations de transport', default => 'Autorisations' })
@section('contenu')
<x-carte titre="Type de document" icone="fa-file-signature">
    <form method="GET" class="row g-2">
        @if ($famille)<input type="hidden" name="famille" value="{{ $famille }}">@endif
        <div class="col-md-6"><select class="form-select" name="type" aria-label="Type de document" onchange="this.form.submit()">
            <option value="">— Choisir le type —</option>
            @foreach ($types as $t)<option value="{{ $t->id }}" @selected($type?->id === $t->id)>{{ $t->libelle }}</option>@endforeach
        </select></div>
    </form>
</x-carte>
@if ($type)
<form method="POST" action="{{ route('masse.store') }}" data-ajax novalidate>
    @csrf <input type="hidden" name="type_id" value="{{ $type->id }}">
    <x-carte titre="Informations communes à toutes les lignes" icone="fa-clone">
        <div class="row">
            @if ($type->famille->value === 'coupe')
                <x-champ nom="essence_id" label="Essence" type="select" :options="$essences" :valeur="array_search('Teck', $essences) ?: null" col="col-md-4" />
            @else
                <x-champ nom="autorisation_importation_id" label="Autorisation d’importation" type="select" requis col="col-md-6"
                    :options="$sources->mapWithKeys(fn ($s) => [$s->id => $s->operateur->raison_sociale.' — '.$s->reference])->all()" />
                <x-champ nom="itineraire_id" label="Itinéraire" type="select" :options="$itineraires" col="col-md-3" />
                <x-champ nom="prefecture_suivi_id" label="Préfecture de suivi" type="select" :options="$prefectures" col="col-md-3" />
            @endif
        </div>
    </x-carte>
    <x-carte titre="Une ligne par document" icone="fa-list">
        <x-repeteur nom="lignes" :minimum="1" ajouter="Ajouter un document">
            <x-slot:modele>@include('masse.ligne', ['i' => '__INDEX__'])</x-slot:modele>
            @foreach (range(0, 2) as $i)@include('masse.ligne', ['i' => $i])@endforeach
        </x-repeteur>
    </x-carte>
    <p class="form-text">« Créer et établir » numérote les documents, prêts à imprimer. Les lignes vides sont ignorées.</p>
    @can('dossier.decider')<button class="btn btn-success mb-3" type="submit" name="suite" value="valider" data-confirmer="Enregistrer et valider tous les documents ?"><i class="fas fa-check"></i> Enregistrer et valider</button>@endcan
    <button class="btn btn-outline-success mb-3" type="submit" name="suite" value="etablir"><i class="fas fa-print"></i> Créer et établir</button>
    <button class="btn btn-outline-primary mb-3" type="submit"><i class="fas fa-save"></i> Créer les brouillons seulement</button>
</form>
@endif
@endsection
