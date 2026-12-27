@extends('layouts.app')
@section('titre', 'Consolidation multi-postes')
@section('icone', 'fa-network-wired')
@section('fil', 'Statistiques')
@section('actions')
    <button class="btn btn-outline-secondary" data-action-url="{{ route('statistiques.consolidation.planifier') }}">{{ $planifiee ? 'Désactiver la planification' : 'Planifier chaque jour' }}</button>
@endsection
@section('contenu')
@if (config('drf.mode') !== 'central')<div class="alert alert-info">Ce poste fonctionne en mode « {{ config('drf.mode') }} ». La consolidation est destinée à l’instance centrale (APP_MODE=central).</div>@endif
<x-carte titre="Dossiers Drive configurés">
    @forelse ($dossiers as $i => $d)
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2"><span><code>{{ $d['chemin'] }}</code> {{ $d['poste'] }}</span>
            <button class="btn btn-sm btn-primary" data-action-url="{{ route('statistiques.consolidation.lancer', ['dossier' => $i]) }}"><i class="fas fa-play"></i> Lancer</button></div>
    @empty<p class="drf-vide">Aucun dossier.</p>@endforelse
    <form method="POST" action="{{ route('statistiques.consolidation.dossier') }}" data-ajax data-recharger-page class="row">
        @csrf
        <x-champ nom="chemin" label="Chemin du dossier synchronisé" requis col="col-md-8" />
        <x-champ nom="poste" label="Code du poste" col="col-md-2" />
        <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-outline-primary w-100" type="submit">Ajouter</button></div>
    </form>
</x-carte>
<x-carte titre="Exécutions passées">
    <x-table-drf :lignes="$executions" vide="Aucune exécution.">
        <x-slot:entetes><th>Début</th><th>Dossier</th><th>Fichiers</th><th>Erreurs</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($executions as $e)
            <tr><td>{{ $e->debut_le->format('d/m/Y H:i') }}</td><td class="text-break">{{ $e->dossier }}</td><td>{{ $e->fichiers_lus }} lus<div class="sous-texte">{{ $e->importes }} importés · {{ $e->ignores }} ignorés</div></td>
                <td>@if ($e->erreurs)<details><summary>{{ count($e->erreurs) }} erreur(s)</summary>@foreach ($e->erreurs as $x)<div class="sous-texte">{{ basename($x['fichier']) }} : {{ $x['message'] }}</div>@endforeach</details>@else 0 @endif</td>
                <td class="text-end">
                <x-actions>
                    @if ($e->erreurs)<li><button type="button" class="dropdown-item" data-action-url="{{ route('statistiques.consolidation.lancer', ['execution' => $e->id]) }}"><i class="fas fa-rotate fa-fw me-2"></i>Relancer les erreurs</button></li>@endif
                </x-actions>
            </td></tr>
        @endforeach
    </x-table-drf>
</x-carte>
@endsection
