@extends('layouts.app')
@section('titre', 'Actes sur le Drive')
@section('icone', 'fa-folder-open')
@section('fil', 'Documents et Drive')
@section('actions')<a class="btn btn-outline-primary" href="{{ route('actes-drive.index', ['actualiser' => 1]) }}"><i class="fas fa-rotate"></i> Relire le Drive</a>@endsection
@section('contenu')
    @if ($erreur)<div class="alert alert-warning">{{ $erreur }}</div>@endif
    <x-filtres class="filtres-une-ligne">
        <x-filtre nom="dossier" label="Dossier du Drive" :options="$dossiers" />
        <x-filtre nom="statut" label="État" :options="\App\Services\ActesDriveService::STATUTS" />
        <x-filtre nom="recherche" label="Nom, numéro, bénéficiaire ou type" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
