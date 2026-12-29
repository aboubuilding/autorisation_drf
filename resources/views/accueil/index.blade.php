@extends('layouts.app')
@section('titre', 'Vue d’ensemble')
@section('icone', 'fa-gauge-high')
@section('fil', 'Tableau de bord')
@section('actions')
    <a class="btn btn-outline-primary" href="{{ route('jour') }}"><i class="fas fa-calendar-day"></i> Activité du jour</a>
    @can('create', \App\Models\Transport::class)<a class="btn btn-primary" href="{{ route('transports.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
    @can('depot.traiter')<a class="btn btn-outline-primary" href="{{ route('depot.index') }}"><i class="fas fa-rotate"></i> Actualiser la boîte de dépôt</a>@endcan
@endsection
@section('contenu')
    {{-- Bandeau d'accueil : salutation, date du jour et choix de la période --}}
    <section class="accueil-hero" aria-label="Période affichée">
        <div class="accueil-hero-texte">
            <p class="accueil-hero-date">{{ \Illuminate\Support\Str::ucfirst(now()->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</p>
            <h2>Bonjour, {{ auth()->user()->name }}</h2>
            <p class="accueil-hero-sous">Activité des autorisations de coupe et de transport — <strong>{{ $filtres['libelle'] }}</strong></p>
        </div>
        <div class="accueil-hero-outils">
            <nav class="periodes periodes-hero" aria-label="Période">
                @foreach (\Illuminate\Support\Arr::except(\App\Services\SuiviPeriodeService::PERIODES, 'perso') as $code => $libelle)
                    <a href="{{ route('tableau-de-bord', array_filter(['periode' => $code, 'type' => request('type')])) }}" @class(['actif' => $filtres['periode'] === $code])
                        @if ($filtres['periode'] === $code) aria-current="true" @endif>{{ $libelle }}</a>
                @endforeach
            </nav>
            <x-filtres class="accueil-filtre">
                <input type="hidden" name="periode" value="{{ $filtres['periode'] }}">
                <x-filtre nom="type" label="Type" :options="$types" />
            </x-filtres>
        </div>
    </section>
    <div id="liste" data-liste>@include($fragment)</div>
@endsection
