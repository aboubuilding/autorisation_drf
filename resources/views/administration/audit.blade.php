@extends('layouts.app')
@section('titre', 'Journal d’audit')
@section('icone', 'fa-shield-halved')
@section('fil', 'Administration')
@section('contenu')
    <x-filtres :export="route('administration.audit.export', request()->query())">
        <x-filtre nom="du" label="Du" type="date" /><x-filtre nom="au" label="Au" type="date" />
        <x-filtre nom="utilisateur" label="Utilisateur" :options="$utilisateurs" />
        <x-filtre nom="action" label="Action" :options="$actions" />
        <x-filtre nom="objet" label="Objet" :options="$objets" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
