<x-table-drf :lignes="$lignes" vide="Aucun lot.">
    <x-slot:entetes><th><x-tri cle="date">Date</x-tri></th><th>Source</th><th>Total</th><th>Validés</th><th>À vérifier</th><th>Rejetés</th><th>En erreur</th><th>Progression</th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $l)
        @php $pct = $l->total_fichiers ? round(100 * ($l->total_fichiers - $l->restants_count) / $l->total_fichiers) : 0; @endphp
        <tr><td>{{ \App\Support\Format::dateHeure($l->debut_le) }}</td><td>{{ $l->dossier_source }}</td><td>{{ $l->total_fichiers }}</td><td>{{ $l->total_valides }}</td>
            <td>{{ $l->total_a_verifier }}</td><td>{{ $l->total_rejetes }}</td><td>{{ $l->erreurs_count }}</td>
            <td><progress max="100" value="{{ $pct }}">{{ $pct }} %</progress> {{ $pct }} %</td><td>{{ ucfirst($l->statut) }}</td>
            <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('reprise.show', $l) }}">Ouvrir</a></td></tr>
    @endforeach
</x-table-drf>
