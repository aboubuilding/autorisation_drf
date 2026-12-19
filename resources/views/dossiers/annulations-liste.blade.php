<x-table-drf :lignes="$lignes" vide="Aucune annulation.">
    <x-slot:entetes><th>Numéro</th><th>Type</th><th>Motif</th><th>Auteur</th><th>Date</th><th>Quantités rendues au quota</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $d)
        <tr>
            <td>{{ $d->numero_complet }}</td><td>{{ $d->type->libelle }}</td><td>{{ $d->motif_annulation }}</td><td>{{ $d->annulateur?->name }}</td><td>@date($d->annule_le)</td>
            <td>{{ $d->famille() === 'transport' ? $d->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') : '—' }}</td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}" title="Détail"><i class="fas fa-eye"></i></a>
                @if ($d->famille() === 'transport')
                    @can('create', \App\Models\Transport::class)<button class="btn btn-sm btn-outline-primary" data-action-url="{{ route('transports.dupliquer', $d) }}" title="Nouveau transport à partir de celui-ci"><i class="fas fa-copy"></i></button>@endcan
                @endif
            </td>
        </tr>
    @endforeach
</x-table-drf>
