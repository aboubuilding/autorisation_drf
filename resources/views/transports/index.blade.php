@extends('layouts.app')
@section('titre', request()->boolean('recents') ? 'Autorisations de transport ajoutées récemment' : 'Autorisations de transport')
@section('icone', 'fa-truck')
@section('actions')
    @can('reprise.lancer')<button class="btn btn-outline-primary" data-action-url="{{ route('transports-historiques.lancer') }}" data-verifier-drive data-confirmer="Vérifier maintenant le dossier DRF TRANSPORT du Drive ? Les nouveaux fichiers sont lus et apparaissent dans les autorisations de transport, sans modifier les originaux."><i class="fas fa-rotate"></i> Vérifier le Drive</button>@endcan
    @can('create', \App\Models\Transport::class)<a class="btn btn-primary" href="{{ route('transports.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
@endsection
@section('contenu')
    {{-- Avancement de « Vérifier le Drive » : mis à jour automatiquement (public/js/app.js, APP.verificationDrive) --}}
    <div class="alert alert-info d-none align-items-center gap-2" role="status" aria-live="polite" data-verification-drive="{{ route('transports-historiques.verification') }}"></div>
    <x-annees famille="transport" />
    <x-filtres :export="route('transports.export', request()->query())">
        <x-filtre nom="numero" label="Numéro" />
        <x-filtre nom="type" label="Type" :options="$types" />
        <x-filtre nom="origine" label="Origine" :options="['drive' => 'Lus dans le Drive', 'application' => 'Saisis dans l’application']" />
        <x-filtre nom="annee" label="Année" type="number" />
        <x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutDossier::options()" />
        <x-filtre nom="decision" label="Décision" :options="['oui' => 'Validés', 'non' => 'Invalidés', 'attente' => 'En attente']" />
        @if (request()->boolean('recents'))<input type="hidden" name="recents" value="1">@endif
        <x-filtre nom="operateur" label="Opérateur" :url="route('transports.operateurs')" :choisi="$operateurChoisi" />
        <x-filtre nom="importation" label="Importation" />
        <x-filtre nom="coupe" label="Coupe citée" />
        <x-filtre nom="liee" label="Liée à" :options="['coupe' => 'Une autorisation de coupe', 'importation' => 'Une autorisation d’importation', 'aucune' => 'Ni l’une ni l’autre']" />
        <x-filtre nom="source" label="Source" :options="\App\Enums\SourceDonnee::options()" />
        <x-filtre nom="du" label="Signée du" type="date" />
        <x-filtre nom="au" label="au" type="date" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
