@extends('layouts.app')
@section('titre', 'Rapprochement')
@section('icone', 'fa-code-compare')
@section('fil', 'Documents et Drive')
@section('actions')
    @can('rapprochement.lancer')<button class="btn btn-primary" data-action-url="{{ route('rapprochement.lancer') }}"><i class="fas fa-play"></i> Lancer un rapprochement</button>@endcan
@endsection
@section('contenu')
    <p class="form-text">Dernier passage : {{ $dernier ? \App\Support\Format::dateHeure($dernier) : 'jamais' }}.</p>
    <x-filtres :export="route('rapprochement.export', request()->query())">
        <x-filtre nom="type" label="Type" :options="\App\Enums\TypeAnomalie::options()" />
        <x-filtre nom="etat" label="État" :options="['ouvertes' => 'Ouvertes', 'resolues' => 'Résolues', 'toutes' => 'Toutes']" />
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
    <x-modale id="resolution" titre="Traiter l’anomalie" action="">
        <x-champ nom="action" label="Résolution" type="select" :options="['regenerer_pdf' => 'PDF régénéré', 'recreer_json' => 'JSON recréé', 'restaure' => 'Fichier restauré', 'ignorer' => 'Ignorer (avec motif)']" requis col="col-12" />
        <x-champ nom="commentaire" label="Commentaire ou motif" type="textarea" requis col="col-12" />
    </x-modale>
@endsection
