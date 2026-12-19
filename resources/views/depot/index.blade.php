@extends('layouts.app')
@section('titre', 'Boîte de dépôt')
@section('icone', 'fa-inbox')
@section('fil', 'Documents et Drive')
@section('actions')<button class="btn btn-outline-primary" data-actualiser><i class="fas fa-rotate"></i> Actualiser</button>@endsection
@section('contenu')
    <x-filtres>
        <x-filtre nom="q" label="Nom" />
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutEntrant::options()" />
    </x-filtres>
    <x-carte><div id="liste" data-liste data-intervalle="{{ config('drf.inbox_scan_minutes') * 60 }}">@include($fragment)</div></x-carte>
@endsection
