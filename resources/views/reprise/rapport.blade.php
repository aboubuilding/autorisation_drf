@extends('layouts.app')
@section('titre', 'Rapport de migration')
@section('icone', 'fa-file-lines')
@section('fil', 'Reprise de l’historique')
@section('actions')
    <a class="btn btn-outline-success" href="{{ route('reprise.rapport', ['format' => 'xlsx']) }}">Excel</a>
    <a class="btn btn-outline-danger" href="{{ route('reprise.rapport', ['format' => 'pdf']) }}">PDF</a>
    @can('reprise.lancer')
        <button class="btn btn-outline-primary" data-action-url="{{ route('reprise.recalculer') }}">Recalculer cumuls et compteurs</button>
        <button class="btn btn-primary" data-action-url="{{ route('reprise.cloturer') }}" data-confirmer="Clôturer la migration ? Les lots ne seront plus modifiables.">Clôturer la migration</button>
    @endcan
@endsection
@section('contenu')
@if ($cloture)<div class="alert alert-success">Migration clôturée le {{ \App\Support\Format::dateHeure($cloture) }}.</div>@endif
<x-carte titre="Synthèse par année et par type">
    <x-table-drf :actions="false" :lignes="$lignes" vide="Aucun lot repris.">
        <x-slot:entetes>@foreach (\App\Support\Tableau::entetes($entetes) as $e)<th>{{ $e }}</th>@endforeach</x-slot:entetes>
        @foreach ($lignes as $l)<tr>@foreach (\App\Support\Tableau::ligne($entetes, collect($l)->all()) as $v)<td><x-cellule :valeur="$v" /></td>@endforeach</tr>@endforeach
    </x-table-drf>
</x-carte>
<div class="row">
    <div class="col-lg-6"><x-carte titre="Trous de numérotation">@forelse ($trous as $t)<div>{{ $t }}</div>@empty<p class="drf-vide">Aucun.</p>@endforelse</x-carte></div>
    <div class="col-lg-6"><x-carte titre="Compteurs">@foreach ($compteurs as $c)<div>{{ $c->type?->serie_numero }} {{ $c->annee ?: '' }} : {{ $c->dernier_numero }}</div>@endforeach</x-carte></div>
</div>
<x-carte titre="Écarts entre cumuls lus et recalculés">
    <x-table-drf :actions="false" :lignes="$ecarts" vide="Aucun écart.">
        <x-slot:entetes><th>Numéro</th><th>Déjà transporté (lu)</th><th>Recalculé</th></x-slot:entetes>
        @foreach ($ecarts as $e)<tr><td>{{ $e[0] }}</td><td>{{ $e[1] }}</td><td>{{ $e[2] }}</td></tr>@endforeach
    </x-table-drf>
</x-carte>
<x-carte titre="Quotas reconstitués">
    <x-table-drf :actions="false" :lignes="$quotas" vide="Aucun.">
        <x-slot:entetes><th>Importation</th><th>Produit</th><th>Autorisé</th><th>Transporté</th><th>Restant</th></x-slot:entetes>
        @foreach ($quotas as $q)<tr><td>{{ $q->reference }}</td><td>{{ $q->libelle_court }}</td><td>{{ $q->quantite_autorisee }}</td><td>{{ $q->quantite_transportee }}</td><td>{{ $q->restant }}</td></tr>@endforeach
    </x-table-drf>
</x-carte>
@endsection
