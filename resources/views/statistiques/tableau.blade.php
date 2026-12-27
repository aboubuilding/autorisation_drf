@extends('layouts.app')
@section('titre', 'Tableau de bord statistique')
@section('icone', 'fa-chart-column')
@section('fil', 'Statistiques')
@section('actions')<button class="btn btn-outline-primary" data-actualiser><i class="fas fa-rotate"></i> Actualiser</button>@endsection
@section('contenu')
    @php $gardes = \Illuminate\Support\Arr::only($filtres, ['type', 'operateur', 'produit', 'source']); @endphp
    <nav class="periodes mb-3" aria-label="Période">
        @foreach (\App\Services\SuiviPeriodeService::PERIODES as $code => $libelle)
            <a href="{{ route('statistiques.tableau', $gardes + ['periode' => $code]) }}" @class(['actif' => $filtres['periode'] === $code])
                @if ($filtres['periode'] === $code) aria-current="true" @endif>{{ $libelle }}</a>
        @endforeach
    </nav>
    <x-filtres class="filtres-une-ligne">
        <input type="hidden" name="periode" value="{{ $filtres['periode'] }}">
        @if ($filtres['periode'] === 'perso')
            <x-filtre nom="du" label="Du" type="date" /><x-filtre nom="au" label="Au" type="date" />
            <x-filtre nom="du2" label="Comparer du" type="date" /><x-filtre nom="au2" label="Comparer au" type="date" />
        @endif
        <x-filtre nom="type" label="Type" :options="$types" /><x-filtre nom="operateur" label="Opérateur" :options="$optionsOperateurs" />
        <x-filtre nom="produit" label="Produit" :options="$optionsProduits" /><x-filtre nom="source" label="Source" :options="\App\Enums\SourceDonnee::options()" />
    </x-filtres>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
@push('scripts')
<script src="{{ asset('app/assets/plugins/apexchart/apexcharts.min.js') }}"></script>
<script src="{{ asset('js/graphiques.js') }}?v={{ filemtime(public_path('js/graphiques.js')) }}"></script>
@endpush
