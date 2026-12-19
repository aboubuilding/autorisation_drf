@extends('layouts.app')
@section('titre', 'Lot n° '.$lot->id)
@section('icone', 'fa-layer-group')
@section('fil', 'Reprise de l’historique | Suivi des lots')
@section('actions')
    @unless (in_array($lot->statut, ['annule', 'cloture']))
        <button class="btn btn-outline-primary" data-action-url="{{ route('reprise.analyser', [$lot, 'action' => 'pilote']) }}">Analyser un échantillon</button>
        <button class="btn btn-primary" data-action-url="{{ route('reprise.analyser', [$lot, 'action' => 'complet']) }}">Analyse complète</button>
        <button class="btn btn-outline-warning" data-action-url="{{ route('reprise.analyser', [$lot, 'action' => 'erreurs']) }}">Relancer les erreurs</button>
        <button class="btn btn-outline-danger" data-action-url="{{ route('reprise.annuler', $lot) }}" data-confirmer="Annuler ce lot ? Les enregistrements qu’il a créés seront supprimés ; les originaux sont conservés.">Annuler le lot</button>
    @endunless
    <a class="btn btn-outline-success" href="{{ route('reprise.exporter', $lot) }}">Exporter le rapport</a>
@endsection
@section('contenu')
<p>Source : <strong>{{ $lot->dossier_source }}</strong> — statut : {{ $lot->statut }} — {{ $lot->total_fichiers }} fichiers, {{ $lot->total_valides }} validés, {{ $lot->total_a_verifier }} à vérifier.
@if ($options['doublons_exacts'] ?? [])<br>Doublons exacts ignorés : {{ implode(', ', $options['doublons_exacts']) }}@endif</p>
<x-carte>
    <form method="GET" class="row g-2 mb-3"><x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutElement::options()" /><div class="col-auto d-flex align-items-end"><button class="btn btn-outline-primary">Filtrer</button></div></form>
    <x-table-drf :lignes="$lignes">
        <x-slot:entetes><th>Fichier</th><th>Statut</th><th>Type</th><th>Score</th><th>Anomalies</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($lignes as $e)
            <tr><td class="text-break">{{ $e->chemin }}</td><td><x-badge-statut :statut="$e->statut" /></td><td>{{ $e->type_detecte }}</td><td>{{ $e->score_confiance }}</td>
                <td>{{ implode(' ', $e->anomalies ?? []) }} {{ $e->message_erreur }}</td>
                <td class="text-end">@can('reprise.verifier')<a class="btn btn-sm btn-outline-primary" href="{{ route('reprise.element', $e) }}">Voir</a>@endcan</td></tr>
        @endforeach
    </x-table-drf>
</x-carte>
@endsection
