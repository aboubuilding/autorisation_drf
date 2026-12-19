<x-table-drf :lignes="$lignes" vide="Aucune anomalie.">
    <x-slot:entetes><th><x-tri cle="type">Type</x-tri></th><th>Enregistrement</th><th>Chemin ou détail</th><th><x-tri cle="date">Détectée le</x-tri></th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $a)
        <tr>
            <td>{{ $a->type->libelle() }}</td>
            <td>@if ($a->transport)<a href="{{ route('transports.show', $a->transport) }}">{{ $a->transport->numero_complet }}</a>@else — @endif</td>
            <td class="text-break">{{ $a->chemin }}</td><td>{{ \App\Support\Format::dateHeure($a->detectee_le) }}</td>
            <td>@if ($a->resolue_le)<span class="badge text-bg-success">résolue</span><div class="sous-texte">{{ $a->commentaire }} {{ $a->resoluePar?->name }}</div>@else<span class="badge text-bg-warning">ouverte</span>@endif</td>
            <td class="text-end">@can('rapprochement.lancer')@unless ($a->resolue_le)<button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#resolution" data-action="{{ route('rapprochement.resoudre', $a) }}">Résoudre</button>@endunless @endcan</td>
        </tr>
    @endforeach
</x-table-drf>
