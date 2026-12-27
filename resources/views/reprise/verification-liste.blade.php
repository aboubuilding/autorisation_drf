<x-table-drf :lignes="$lignes" vide="Aucun document à vérifier.">
    <x-slot:entetes><th>Fichier</th><th>Type · Score</th><th>Numéro · Date</th><th>Anomalies</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $e)
        <tr><td class="text-break">{{ $e->nom_fichier }}</td><td>{{ $e->type_detecte }}<div class="sous-texte">Score : {{ $e->score_confiance }}</div></td><td>{{ $e->donnees_extraites['numero'] ?? '—' }}<div class="sous-texte">{{ \App\Support\Format::date($e->donnees_extraites['date_signature'] ?? null) }}</div></td><td>{{ implode(' ', $e->anomalies ?? []) }}</td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('reprise.element', $e) }}"><i class="fas fa-check fa-fw me-2"></i>Vérifier</a></li>
                </x-actions>
            </td></tr>
    @endforeach
</x-table-drf>
