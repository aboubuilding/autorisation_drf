<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro</x-tri></th><th><x-tri cle="date">Date</x-tri></th><th class="text-end"><x-tri cle="montant">Montant</x-tri></th>
        <th>Importation</th><th>Transport lié</th><th>Pièce jointe</th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $q)
        <tr>
            <td>{{ $q->numero }}</td><td>@date($q->date_quittance)</td><td class="text-end">@nombre($q->montant)</td>
            <td><a href="{{ route('sources.show', $q->autorisation_importation_id) }}">{{ $q->source->reference }}</a></td>
            <td>@if ($q->transportActif)<a href="{{ route('transports.show', $q->transportActif) }}">{{ $q->transportActif->libelleNumero() }}</a>@else<span class="badge text-bg-success">non utilisée</span>@endif</td>
            <td>@foreach ($q->fichiers as $f)<a href="{{ route('fichiers.voir', $f) }}" target="_blank"><i class="fas fa-paperclip"></i></a> @endforeach</td>
            <td class="text-end text-nowrap">
                @can('update', $q->source)
                    @unless ($q->transportActif)
                        <button class="btn btn-sm btn-outline-primary" title="Modifier" data-bs-toggle="modal" data-bs-target="#quittance" data-action="{{ route('quittances.update', $q) }}" data-methode="PUT" data-titre="Modifier la quittance"
                            data-modal-valeurs="{{ json_encode(['autorisation_importation_id' => $q->autorisation_importation_id, 'numero' => $q->numero, 'date_quittance' => $q->date_quittance->toDateString(), 'montant' => $q->montant, 'observations' => $q->observations]) }}"><i class="fas fa-pen"></i></button>
                    @endunless
                    <button class="btn btn-sm btn-outline-secondary" title="Joindre le scan" data-bs-toggle="modal" data-bs-target="#scan" data-action="{{ route('quittances.piece', $q) }}" data-titre="Scan de la quittance {{ $q->numero }}"><i class="fas fa-upload"></i></button>
                @endcan
            </td>
        </tr>
    @endforeach
</x-table-drf>
