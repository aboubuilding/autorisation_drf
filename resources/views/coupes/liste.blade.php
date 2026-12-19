<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Enums\StatutDossier::cases() as $s)<span class="badge text-bg-{{ $s->couleur() }}">{{ $s->libelle() }} : {{ $compteurs[$s->value] }}</span>@endforeach
</div>
<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro complet</x-tri></th><th>Type</th><th><x-tri cle="date">Signature</x-tri></th><th>Bénéficiaire</th><th>Essences</th>
        <th class="text-end"><x-tri cle="pieds">Pieds</x-tri></th><th class="text-end"><x-tri cle="volume">Volume (m³)</x-tri></th><th class="text-end">Superficie (ha)</th>
        <th>Préfecture</th><th><x-tri cle="statut">Statut</x-tri></th><th>Source</th><th>Classement</th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $a)
        <tr data-href="{{ route('coupes.show', $a) }}">
            <td><a href="{{ route('coupes.show', $a) }}">{{ $a->libelleNumero() }}</a></td><td>{{ $a->type->libelle }}</td><td>@date($a->date_signature)</td>
            <td>{{ $a->beneficiaire?->raison_sociale }}</td><td>{{ $a->essences->pluck('essence.nom_commun')->implode(', ') }}</td>
            <td class="text-end">@nombre($a->nb_pieds)</td><td class="text-end">{{ \App\Support\Format::nombre($a->volume_m3, 3) }}</td><td class="text-end">{{ \App\Support\Format::nombre($a->superficie_ha, 2) }}</td>
            <td>{{ $a->prefecture }}</td><td><x-badge-statut :statut="$a->statut" /></td><td>{{ $a->source->libelle() }}</td><td>{{ $a->donnees['classement'] ?? $a->type->classement }}</td>
            <td class="text-end text-nowrap actions-ligne">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('coupes.show', $a) }}" title="Ouvrir"><i class="fas fa-eye"></i></a>
                @can('update', $a)<a class="btn btn-sm btn-outline-primary" href="{{ route('coupes.edit', $a) }}" title="Modifier"><i class="fas fa-pen"></i></a>@endcan
                @can('imprimer', $a)<a class="btn btn-sm btn-outline-secondary" href="{{ route('coupes.show', $a) }}" title="Imprimer"><i class="fas fa-print"></i></a>@endcan
                @if ($a->estEmis())@canany(['brouillon.gerer', 'dossier.valider'])<button class="btn btn-sm btn-outline-secondary" data-action-url="{{ route('coupes.renouveler', $a) }}" data-confirmer="Renouveler cette autorisation ?" title="Renouveler"><i class="fas fa-rotate"></i></button>@endcanany @endif
            </td>
        </tr>
    @endforeach
</x-table-drf>
