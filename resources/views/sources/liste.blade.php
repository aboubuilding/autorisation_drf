<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="reference">Référence</x-tri></th><th><x-tri cle="date">Date</x-tri></th><th>Opérateur</th><th>Provenance</th><th>Type</th>
        <th class="text-end">Autorisé</th><th class="text-end">Transporté</th><th class="text-end"><x-tri cle="restant">Restant</x-tri></th>
        <th><x-tri cle="statut">Statut</x-tri></th><th>Source</th><th class="text-end">Transports</th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $s)
        <tr data-href="{{ route('sources.show', $s) }}">
            <td><a href="{{ route('sources.show', $s) }}">{{ $s->reference }}</a></td><td>@date($s->date_autorisation)</td>
            <td>{{ $s->operateur->raison_sociale }}</td><td>{{ $s->provenance ?: '—' }}</td><td>{{ $s->type->libelle }}</td>
            <td class="text-end">@nombre($s->total)</td><td class="text-end">@nombre($s->transporte)</td><td class="text-end">@nombre($s->restant)</td>
            <td><x-badge-statut :statut="$s->statut" /></td><td>{{ $s->source->libelle() }}</td><td class="text-end">{{ $s->transports_count }}</td>
            <td class="text-end text-nowrap actions-ligne">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('sources.show', $s) }}" title="Ouvrir"><i class="fas fa-eye"></i></a>
                @can('update', $s)
                    @if ($s->statut->value !== 'annulee')
                        <button class="btn btn-sm btn-outline-danger" title="Annuler" data-action-url="{{ route('sources.annuler', $s) }}" data-motif="Motif de l’annulation"><i class="fas fa-ban"></i></button>
                    @endif
                @endcan
            </td>
        </tr>
    @endforeach
</x-table-drf>
