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
<p>Source : <strong>{{ $lot->dossier_source }}</strong> — statut : {{ $lot->statut }} — {{ $lot->total_fichiers }} fichiers, {{ $lot->total_valides }} repris, {{ $lot->total_a_verifier }} à vérifier.
@if ($options['doublons_exacts'] ?? [])<br>Doublons exacts ignorés : {{ implode(', ', $options['doublons_exacts']) }}@endif</p>
@unless ($lot->statut === 'annule')
<x-carte titre="Dossiers validés ou non, pour l’ensemble du lot" icone="fa-check-double">
    <p class="mb-2">Choix actuel : <strong>{{ $lot->dossier_valide === null ? 'aucun (document par document)' : ($lot->dossier_valide ? 'tous validés' : 'tous non validés') }}</strong>.
        Il s’applique aux dossiers déjà repris et à ceux qui restent à reprendre. Seuls les validés entrent dans les statistiques.</p>
    <button class="btn btn-success" data-action-url="{{ route('reprise.decision', [$lot, 'valide' => 1]) }}" data-confirmer="Déclarer validés tous les dossiers du lot ?"><i class="fas fa-check"></i> Tout le lot validé</button>
    <button class="btn btn-outline-danger" data-action-url="{{ route('reprise.decision', [$lot, 'valide' => 0]) }}" data-confirmer="Déclarer non validés tous les dossiers du lot ?"><i class="fas fa-xmark"></i> Tout le lot non validé</button>
</x-carte>
@endunless
<x-carte>
    <form method="GET" class="row g-2 mb-3"><x-filtre nom="statut" label="Statut" :options="\App\Enums\StatutElement::options()" /><div class="col-auto d-flex align-items-end"><button class="btn btn-outline-primary">Filtrer</button></div></form>
    <x-table-drf :lignes="$lignes">
        <x-slot:entetes><th>Fichier</th><th>Statut</th><th>Type</th><th>Score</th><th>Anomalies</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($lignes as $e)
            <tr><td class="text-break">{{ $e->chemin }}</td><td><x-badge-statut :statut="$e->statut" /></td><td>{{ $e->type_detecte }}</td><td>{{ $e->score_confiance }}</td>
                <td>{{ implode(' ', $e->anomalies ?? []) }} {{ $e->message_erreur }}</td>
                <td class="text-end">
                <x-actions>
                    @can('reprise.verifier')<li><a class="dropdown-item" href="{{ route('reprise.element', $e) }}"><i class="fas fa-eye fa-fw me-2"></i>Voir</a></li>@endcan
                </x-actions>
            </td></tr>
        @endforeach
    </x-table-drf>
</x-carte>
@endsection
