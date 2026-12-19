@extends('layouts.app')
@section('titre', 'Autorisations de transport')
@section('icone', 'fa-truck')
@section('actions')
    @can('create', \App\Models\Transport::class)<a class="btn btn-primary" href="{{ route('transports.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
@endsection
@section('contenu')
    <x-filtres :export="route('transports.export', request()->query())">
        <x-filtre nom="numero" label="Numéro" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="annee" label="Année" type="number" />
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutDossier::options()" />
        <x-filtre nom="operateur" label="Opérateur" :options="$operateurs" />
        <x-filtre nom="importation" label="Importation" />
        <x-filtre nom="source" label="Source" :options="\App\Enums\SourceDonnee::options()" />
        <x-filtre nom="du" label="Signée du" type="date" />
        <x-filtre nom="au" label="au" type="date" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
