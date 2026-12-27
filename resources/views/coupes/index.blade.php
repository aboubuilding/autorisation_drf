@extends('layouts.app')
@section('titre', request()->boolean('recents') ? 'Autorisations de coupe ajoutées récemment' : 'Autorisations de coupe et de dégagement')
@section('icone', 'fa-tree')
@section('actions')
    @can('create', \App\Models\AutorisationCoupe::class)<a class="btn btn-primary" href="{{ route('coupes.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
@endsection
@section('contenu')
    <x-annees famille="coupe" />
    <x-filtres :export="route('coupes.export', request()->query())">
        <x-filtre nom="numero" label="Numéro" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="annee" label="Année" type="number" />
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutDossier::options()" />
        <x-filtre nom="decision" label="Décision" :options="['oui' => 'Validés', 'non' => 'Invalidés', 'attente' => 'En attente']" />
        @if (request()->boolean('recents'))<input type="hidden" name="recents" value="1">@endif
        <x-filtre nom="beneficiaire" label="Bénéficiaire" :options="$beneficiaires" />
        <x-filtre nom="prefecture" label="Préfecture" />
        <x-filtre nom="du" label="Signée du" type="date" />
        <x-filtre nom="au" label="au" type="date" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
