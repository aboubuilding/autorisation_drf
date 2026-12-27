<x-table-drf :lignes="$lignes" vide="Aucun lot.">
    <x-slot:entetes><th><x-tri cle="date">Date</x-tri></th><th>Source</th><th>Fichiers</th><th>Progression</th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $l)
        @php $pct = $l->total_fichiers ? round(100 * ($l->total_fichiers - $l->restants_count) / $l->total_fichiers) : 0; @endphp
        <tr><td>{{ \App\Support\Format::dateHeure($l->debut_le) }}</td><td>{{ $l->dossier_source }}</td><td>{{ $l->total_fichiers }} au total<div class="sous-texte">{{ $l->total_valides }} validés · {{ $l->total_a_verifier }} à vérifier · {{ $l->total_rejetes }} rejetés · {{ $l->erreurs_count }} en erreur</div></td>
            <td><progress max="100" value="{{ $pct }}">{{ $pct }} %</progress> {{ $pct }} %</td><td>{{ ucfirst($l->statut) }}</td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('reprise.show', $l) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                </x-actions>
            </td></tr>
    @endforeach
</x-table-drf>
