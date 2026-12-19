@extends('layouts.app')
@section('titre', 'Aperçu et impression')
@section('icone', 'fa-print')
@section('contenu')
    <x-filtres>
        <x-filtre nom="famille" label="Famille" :options="\App\Enums\Famille::options()" />
        <x-filtre nom="numero" label="Numéro" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
