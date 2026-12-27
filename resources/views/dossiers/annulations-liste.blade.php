<x-table-drf :lignes="$lignes" vide="Aucune annulation.">
    <x-slot:entetes><th>Numéro</th><th>Motif</th><th>Annulée par</th><th>Quantités rendues au quota</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $d)
        <tr>
            <td>{{ $d->libelle_numero }}<div class="sous-texte">{{ $d->type->libelle }}</div></td><td>{{ $d->motif_annulation }}</td><td>{{ $d->annulateur?->name }}<div class="sous-texte">@date($d->annule_le)</div></td>
            <td>{{ $d->famille() === 'transport' ? $d->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') : '—' }}</td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}"><i class="fas fa-eye fa-fw me-2"></i>Détail</a></li>
                    @if ($d->famille() === 'transport') @can('create', \App\Models\Transport::class)<li><button type="button" class="dropdown-item" data-action-url="{{ route('transports.dupliquer', $d) }}"><i class="fas fa-copy fa-fw me-2"></i>Nouveau transport à partir de celui-ci</button></li>@endcan @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
