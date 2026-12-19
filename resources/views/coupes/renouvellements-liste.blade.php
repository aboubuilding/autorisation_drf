<x-table-drf :lignes="$lignes" vide="Aucune autorisation renouvelable.">
    <x-slot:entetes><th>Autorisation d’origine</th><th>Date</th><th>Bénéficiaire</th><th>Statut</th><th>Chaîne des renouvellements</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $a)
        <tr>
            <td><a href="{{ route('coupes.show', $a) }}">{{ $a->numero_complet }}</a></td><td>@date($a->date_signature)</td><td>{{ $a->beneficiaire?->raison_sociale }}</td>
            <td><x-badge-statut :statut="$a->statut" /></td>
            <td><ul class="chaine mb-0">@foreach ($chaines[$a->id] as $c)<li><a href="{{ route('coupes.show', $c) }}">{{ $c->libelleNumero() }}</a> <x-badge-statut :statut="$c->statut" /></li>@endforeach</ul></td>
            <td class="text-end">
                @php $dernier = $chaines[$a->id]->filter->estEmis()->last(); @endphp
                @if ($dernier)@canany(['brouillon.gerer', 'dossier.valider'])<button class="btn btn-sm btn-primary" data-action-url="{{ route('coupes.renouveler', $dernier) }}" data-confirmer="Créer un renouvellement pré-rempli ?"><i class="fas fa-rotate"></i> Renouveler</button>@endcanany @endif
            </td>
        </tr>
    @endforeach
</x-table-drf>
