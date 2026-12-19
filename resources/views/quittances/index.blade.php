@extends('layouts.app')
@section('titre', 'Quittances')
@section('icone', 'fa-receipt')
@section('fil', 'Importations et quittances')
@section('actions')
    @can('sources.gerer')<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#quittance" data-action="{{ route('quittances.store') }}" data-titre="Nouvelle quittance"><i class="fas fa-plus"></i> Nouvelle quittance</button>@endcan
@endsection
@section('contenu')
    <x-filtres>
        <x-filtre nom="numero" label="Numéro" />
        <x-filtre nom="usage" label="Usage" :options="['libre' => 'Non utilisées', 'utilisee' => 'Déjà utilisées']" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
    <x-modale id="quittance" titre="Quittance" :action="route('quittances.store')">
        <x-champ nom="autorisation_importation_id" label="Dossier source" type="select" :options="$sources" requis col="col-12" />
        <x-champ nom="numero" label="Numéro" requis />
        <x-champ nom="date_quittance" label="Date" type="date" requis />
        <x-champ nom="montant" label="Montant (FCFA)" type="number" />
        <x-champ nom="piece" label="Scan" type="file" />
        <x-champ nom="observations" label="Observations" type="textarea" col="col-12" />
    </x-modale>
    <x-modale id="scan" titre="Joindre le scan" action="">
        <x-champ nom="piece" label="Fichier (PDF, JPG, PNG)" type="file" col="col-12" />
    </x-modale>
@endsection
