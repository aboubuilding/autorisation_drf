@extends('layouts.app')
@section('titre', 'Renouvellements')
@section('icone', 'fa-rotate')
@section('fil', 'Autorisations de coupe')
@section('contenu')
    <x-filtres><x-filtre nom="numero" label="Numéro d’origine" /></x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
