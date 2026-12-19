@extends('layouts.app')
@section('titre', 'Autorisations d’importation')
@section('icone', 'fa-file-import')
@section('fil', 'Importations et quittances')
@section('actions')
    @can('sources.gerer')<a class="btn btn-primary" href="{{ route('sources.create') }}"><i class="fas fa-plus"></i> Nouvelle importation</a>@endcan
@endsection
@section('contenu')
    <x-filtres :export="route('sources.export', request()->query())">
        <x-filtre nom="q" label="Référence" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="operateur" label="Opérateur" :options="$operateurs" />
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutSource::options()" />
        <x-filtre nom="du" label="Du" type="date" />
        <x-filtre nom="au" label="Au" type="date" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
