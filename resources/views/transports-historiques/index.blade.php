@extends('layouts.app')
@section('titre', request('categorie') && isset(\App\Models\TransportHistorique::CATEGORIES[request('categorie')]) ? 'Transports lus dans le Drive — '.\App\Models\TransportHistorique::CATEGORIES[request('categorie')] : 'Transports lus dans le Drive')
@section('icone', 'fa-truck')
@section('fil', 'Autorisations de transport')
@section('actions')
    @can('reprise.lancer')<button class="btn btn-primary" data-action-url="{{ route('transports-historiques.lancer') }}" data-confirmer="Vérifier le dossier DRF TRANSPORT ? Les nouveaux fichiers seront lus puis rangés par année, sans modifier les originaux."><i class="fas fa-rotate"></i> Vérifier le dossier</button>@endcan
    <a class="btn btn-outline-success" href="{{ route('transports-historiques.export', request()->query()) }}" data-export><i class="fas fa-file-excel"></i> Excel</a>
@endsection
@section('contenu')
    <x-annees famille="historique" />
    <x-filtres class="filtres-une-ligne">
        <x-filtre nom="annee" label="Année" :options="$options['annees']" />
        <x-filtre nom="categorie" label="Origine" :options="\App\Models\TransportHistorique::CATEGORIES" />
        <x-filtre nom="famille" label="Produit" :options="$options['familles']" />
        <x-filtre nom="region" label="Région" :options="$options['regions']" />
        <x-filtre nom="regime" label="Taxes" :options="\App\Models\TransportHistorique::REGIMES" />
        <x-filtre nom="statut" label="Actes" :options="['invalide' => 'Invalidés', 'doublon' => 'Doublons écartés', 'incomplet' => 'Incomplets']" />
        <x-filtre nom="recherche" label="Bénéficiaire ou lieu" />
    </x-filtres>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
@push('scripts')
<script src="{{ asset('app/assets/plugins/apexchart/apexcharts.min.js') }}"></script>
<script src="{{ asset('js/graphiques.js') }}?v={{ filemtime(public_path('js/graphiques.js')) }}"></script>
@endpush
