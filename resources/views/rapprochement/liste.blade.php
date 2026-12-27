<x-table-drf :lignes="$lignes" vide="Aucune anomalie.">
    <x-slot:entetes><th><x-tri cle="type">Type</x-tri></th><th>Enregistrement</th><th>Chemin ou détail</th><th><x-tri cle="date">Détectée le</x-tri></th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $a)
        <tr>
            <td>{{ $a->type->libelle() }}</td>
            <td>@if ($a->transport)<a href="{{ route('transports.show', $a->transport) }}">{{ $a->transport->libelle_numero }}</a>@else — @endif</td>
            <td class="text-break">{{ $a->chemin }}</td><td>{{ \App\Support\Format::dateHeure($a->detectee_le) }}</td>
            <td>@if ($a->resolue_le)<span class="badge text-bg-success">résolue</span><div class="sous-texte">{{ $a->commentaire }} {{ $a->resoluePar?->name }}</div>@else<span class="badge text-bg-warning">ouverte</span>@endif</td>
            <td class="text-end">
                <x-actions>
                    @if ($a->transport)<li><a class="dropdown-item" href="{{ route('transports.show', $a->transport) }}"><i class="fas fa-eye fa-fw me-2"></i>Voir l’enregistrement</a></li>@endif
                    @can('rapprochement.lancer')@unless ($a->resolue_le)<li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#resolution" data-action="{{ route('rapprochement.resoudre', $a) }}"><i class="fas fa-check fa-fw me-2"></i>Résoudre</button></li>@endunless @endcan
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
