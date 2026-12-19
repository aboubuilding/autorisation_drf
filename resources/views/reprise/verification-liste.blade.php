<x-table-drf :lignes="$lignes" vide="Aucun document à vérifier.">
    <x-slot:entetes><th>Fichier</th><th>Type</th><th>Numéro</th><th>Date</th><th>Score</th><th>Anomalies</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $e)
        <tr><td class="text-break">{{ $e->nom_fichier }}</td><td>{{ $e->type_detecte }}</td><td>{{ $e->donnees_extraites['numero'] ?? '—' }}</td>
            <td>{{ \App\Support\Format::date($e->donnees_extraites['date_signature'] ?? null) }}</td><td>{{ $e->score_confiance }}</td><td>{{ implode(' ', $e->anomalies ?? []) }}</td>
            <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('reprise.element', $e) }}">Vérifier</a></td></tr>
    @endforeach
</x-table-drf>
