@extends('layouts.app')
@section('titre', 'Tableau de bord statistique')
@section('icone', 'fa-chart-column')
@section('fil', 'Statistiques')
@section('actions')<button class="btn btn-outline-primary" data-actualiser><i class="fas fa-rotate"></i> Actualiser</button>@endsection
@section('contenu')
    <x-filtres>
        <x-filtre nom="du" label="Du" type="date" /><x-filtre nom="au" label="Au" type="date" />
        <x-filtre nom="type" label="Type" :options="$types" /><x-filtre nom="operateur" label="Opérateur" :options="$optionsOperateurs" />
        <x-filtre nom="produit" label="Produit" :options="$optionsProduits" /><x-filtre nom="source" label="Source" :options="\App\Enums\SourceDonnee::options()" />
        <x-filtre nom="du2" label="Comparer du" type="date" /><x-filtre nom="au2" label="Comparer au" type="date" />
    </x-filtres>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
@push('scripts')
<script src="{{ asset('app/assets/plugins/apexchart/apexcharts.min.js') }}"></script>
<script src="{{ asset('js/graphiques.js') }}?v={{ config('drf.version') }}"></script>
@endpush
