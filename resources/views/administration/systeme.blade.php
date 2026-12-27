@extends('layouts.app')
@section('titre', 'Sauvegardes et état du système')
@section('icone', 'fa-server')
@section('fil', 'Administration')
@section('actions')
    <button class="btn btn-primary" data-action-url="{{ route('administration.systeme.sauvegarder') }}"><i class="fas fa-database"></i> Lancer une sauvegarde</button>
    <button class="btn btn-outline-primary" data-action-url="{{ route('administration.systeme.relancer') }}">Relancer l’archivage</button>
@endsection
@section('contenu')
@if ($erreur)<div class="alert alert-danger">{{ $erreur }}</div>@endif
<div class="row g-3 mb-3">
    <div class="col-md-3"><x-carte-kpi libelle="Dernière sauvegarde" :valeur="$sauvegardes ? date('d/m/Y H:i', $sauvegardes[0]['date']) : 'aucune'" icone="fa-database" :detail="$sauvegardes ? \App\Support\Format::taille($sauvegardes[0]['taille']).' — '.$sauvegardes[0]['chemin'] : null" /></div>
    <div class="col-md-3"><x-carte-kpi libelle="Espace disque libre" :valeur="\App\Support\Format::taille($libre)" icone="fa-hard-drive" :detail="'sur '.\App\Support\Format::taille($total)" /></div>
    <div class="col-md-3"><x-carte-kpi libelle="Archivage en attente" :valeur="$attente" icone="fa-cloud-arrow-up" :detail="$echecs.' tâche(s) en échec'" /></div>
    <div class="col-md-3"><x-carte-kpi libelle="Version" :valeur="config('drf.version')" icone="fa-tag" :detail="'Poste '.config('drf.poste_code').', mode '.config('drf.mode')" /></div>
</div>
<div class="row">
    <div class="col-lg-7"><x-carte titre="Sauvegardes">
        <table class="table table-sm"><thead><tr><th>Fichier</th><th>Date</th><th>Taille</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse ($sauvegardes as $s)<tr><td>{{ $s['nom'] }}</td><td>{{ date('d/m/Y H:i', $s['date']) }}</td><td>{{ \App\Support\Format::taille($s['taille']) }}</td>
                <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('administration.systeme.telecharger', $s['nom']) }}"><i class="fas fa-download fa-fw me-2"></i>Télécharger</a></li>
                </x-actions>
            </td></tr>
            @empty<tr><td colspan="4" class="drf-vide">Aucune sauvegarde.</td></tr>@endforelse
        </tbody></table>
    </x-carte></div>
    <div class="col-lg-5">
        <x-carte titre="Dernières exécutions des tâches planifiées">
            @foreach ($taches as $nom => $date)<div class="d-flex justify-content-between"><span>{{ $nom }}</span><span>{{ $date ? \App\Support\Format::dateHeure($date) : 'jamais' }}</span></div>@endforeach
        </x-carte>
        <x-carte titre="Test de restauration">
            <p>{{ $test ? 'Dernier test le '.\App\Support\Format::date($test['date']).' par '.$test['par'].' : '.$test['resultat'] : 'Aucun test consigné.' }}</p>
            <form method="POST" action="{{ route('administration.systeme.restauration') }}" data-ajax data-recharger-page class="row" novalidate>
                @csrf
                <x-champ nom="date" label="Date du test" type="date" requis col="col-12" />
                <x-champ nom="resultat" label="Résultat" type="textarea" requis col="col-12" />
                <div class="col-12"><button class="btn btn-outline-primary" type="submit">Consigner</button></div>
            </form>
        </x-carte>
    </div>
</div>
@endsection
