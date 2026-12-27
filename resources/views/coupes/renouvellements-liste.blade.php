<x-table-drf :lignes="$lignes" vide="Aucune autorisation renouvelable.">
    <x-slot:entetes><th>Autorisation d’origine</th><th>Date</th><th>Bénéficiaire</th><th>Statut</th><th>Chaîne des renouvellements</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $a)
        <tr>
            <td><a href="{{ route('coupes.show', $a) }}">{{ $a->libelle_numero }}</a></td><td>@date($a->date_signature)</td><td>{{ $a->beneficiaire?->raison_sociale }}</td>
            <td><x-badge-statut :statut="$a->statut" /></td>
            <td><ul class="chaine mb-0">@foreach ($chaines[$a->id] as $c)<li><a href="{{ route('coupes.show', $c) }}">{{ $c->libelleNumero() }}</a> <x-badge-statut :statut="$c->statut" /></li>@endforeach</ul></td>
            <td class="text-end">
                <x-actions>
                    @php $dernier = $chaines[$a->id]->filter->estEmis()->last(); @endphp
                    <li><a class="dropdown-item" href="{{ route('coupes.show', $a) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                    @if ($dernier)@can('brouillon.gerer')<li><button type="button" class="dropdown-item" data-action-url="{{ route('coupes.renouveler', $dernier) }}" data-confirmer="Créer un renouvellement pré-rempli ?"><i class="fas fa-rotate fa-fw me-2"></i>Renouveler</button></li>@endcan @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
