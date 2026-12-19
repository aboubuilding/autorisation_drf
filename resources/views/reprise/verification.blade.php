@extends('layouts.app')
@section('titre', 'Vérification des documents')
@section('icone', 'fa-magnifying-glass')
@section('fil', 'Reprise de l’historique')
@section('contenu')
    <x-filtres>
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutElement::options()" />
        <x-filtre nom="score_max" label="Score maximal" type="number" />
        <x-filtre nom="anomalie" label="Anomalie" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
