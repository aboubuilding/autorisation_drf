@extends('layouts.app')
@section('titre', 'Suivi des quotas')
@section('icone', 'fa-gauge')
@section('fil', 'Importations et quittances')
@section('contenu')
    <x-filtres>
        <x-filtre nom="operateur" label="Opérateur" :options="$operateurs" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="alerte" label="Restant" :options="['1' => 'Sous le seuil']" />
    </x-filtres>
    <p class="form-text">Seuil d’alerte : {{ $seuil }} {{ $mode === 'quantite' ? 'unités' : '% du total autorisé' }}.</p>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
