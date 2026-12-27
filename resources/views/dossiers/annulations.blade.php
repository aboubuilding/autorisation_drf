@extends('layouts.app')
@section('titre', 'Annulations')
@section('icone', 'fa-ban')
@section('actions')
    @can('dossier.annuler')<a class="btn btn-outline-danger" href="{{ route('transports.index', ['statut' => 'valide']) }}">Annuler une autorisation établie</a>@endcan
@endsection
@section('contenu')
    <x-filtres><x-filtre nom="famille" label="Famille" :options="\App\Enums\Famille::options()" /></x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
