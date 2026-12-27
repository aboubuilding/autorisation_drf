<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Enums\StatutDossier::cases() as $s)<span class="badge text-bg-{{ $s->couleur() }}">{{ $s->libelle() }} : {{ $compteurs[$s->value] }}</span>@endforeach
</div>
<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro</x-tri></th><th><x-tri cle="date">Signature</x-tri></th><th>Bénéficiaire</th>
        <th><x-tri cle="pieds">Pieds</x-tri> · <x-tri cle="volume">Volume</x-tri></th><th><x-tri cle="statut">Statut</x-tri></th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $a)
        <tr data-href="{{ route('coupes.show', $a) }}">
            <td><a href="{{ route('coupes.show', $a) }}">{{ $a->libelleNumero() }}</a><div class="sous-texte">{{ $a->type->libelle }}</div></td>
            <td>@date($a->date_signature)</td>
            <td>{{ $a->beneficiaire?->raison_sociale }}<div class="sous-texte">{{ $a->prefecture }}</div></td>
            <td>@nombre($a->nb_pieds) pieds · {{ \App\Support\Format::nombre($a->volume_m3, 3) }} m³<div class="sous-texte">{{ \App\Support\Format::nombre($a->superficie_ha, 2) }} ha · {{ $a->essences->pluck('essence.nom_commun')->implode(', ') }}</div></td>
            <td><x-badge-statut :statut="$a->statut" /> <x-badge-decision :dossier="$a" /><div class="sous-texte">{{ collect([$a->source->libelle(), $a->donnees['classement'] ?? $a->type->classement])->filter()->implode(' · ') }}</div></td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('coupes.show', $a) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                    @can('decider', $a)
                        @if ($a->dossier_valide !== true)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.decision', ['coupe', $a->id]) }}?valide=1" data-confirmer="Le dossier a été validé ?"><i class="fas fa-check fa-fw me-2"></i>Dossier validé</button></li>@endif
                        @if ($a->dossier_valide !== false)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.decision', ['coupe', $a->id]) }}?valide=0" data-confirmer="Le dossier n’a pas été validé ?"><i class="fas fa-xmark fa-fw me-2"></i>Non validé</button></li>@endif
                    @endcan
                    @can('invalider', $a)<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('dossiers.invalider', ['coupe', $a->id]) }}" data-motif="Motif de l’invalidation" data-confirmer="Invalider {{ $a->libelle_numero }} ?"><i class="fas fa-circle-xmark fa-fw me-2"></i>Invalider</button></li>@endcan
                    @can('retablir', $a)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.retablir', ['coupe', $a->id]) }}" data-motif="Motif du rétablissement (facultatif)" data-motif-facultatif="1" data-confirmer="Rétablir {{ $a->libelle_numero }} ?"><i class="fas fa-rotate-left fa-fw me-2"></i>Rétablir</button></li>@endcan
                    @can('update', $a)<li><a class="dropdown-item" href="{{ route('coupes.edit', $a) }}"><i class="fas fa-pen fa-fw me-2"></i>Modifier</a></li>@endcan
                    @can('imprimer', $a)<li><a class="dropdown-item" href="{{ route('coupes.show', $a) }}"><i class="fas fa-print fa-fw me-2"></i>Imprimer</a></li>@endcan
                    @if ($a->estEmis())@can('brouillon.gerer')<li><button type="button" class="dropdown-item" data-action-url="{{ route('coupes.renouveler', $a) }}" data-confirmer="Renouveler cette autorisation ?"><i class="fas fa-rotate fa-fw me-2"></i>Renouveler</button></li>@endcan @endif
                    @if ($a->statut->value !== 'brouillon')@can('delete', $a)<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('dossiers.supprimer', ['coupe', $a->id]) }}" data-methode="DELETE" data-motif="Motif de la suppression" data-confirmer="Supprimer {{ $a->libelle_numero }} ? Les quantités reviendront en stock."><i class="fas fa-trash fa-fw me-2"></i>Supprimer</button></li>@endcan @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
