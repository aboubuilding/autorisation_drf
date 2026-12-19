@extends('layouts.app')
@section('titre', 'Vue d’ensemble')
@section('icone', 'fa-gauge-high')
@section('fil', 'Tableau de bord')
@section('actions')
    @can('create', \App\Models\Transport::class)<a class="btn btn-primary" href="{{ route('transports.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
    @can('depot.traiter')<a class="btn btn-outline-primary" href="{{ route('depot.index') }}"><i class="fas fa-rotate"></i> Actualiser la boîte de dépôt</a>@endcan
@endsection
@section('contenu')
    <x-filtres>
        <x-filtre nom="periode" label="Période" :options="['jour' => 'Aujourd’hui', 'mois' => 'Ce mois', 'annee' => 'Cette année']" />
        <x-filtre nom="type" label="Type" :options="$types" />
    </x-filtres>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
