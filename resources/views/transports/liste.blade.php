<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Enums\StatutDossier::cases() as $s)
        <a class="badge text-bg-{{ $s->couleur() }} text-decoration-none" href="{{ route('transports.index', ['statut' => $s->value] + request()->except('statut', 'page')) }}">{{ $s->libelle() }} : {{ $compteurs[$s->value] }}</a>
    @endforeach
</div>
<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro complet</x-tri></th><th>Type</th><th><x-tri cle="date">Signature</x-tri></th><th>Opérateur</th><th>Importation</th>
        <th>Produits</th><th><x-tri cle="statut">Statut</x-tri></th><th><x-tri cle="expiration">Expiration</x-tri></th><th>Source</th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $t)
        <tr data-href="{{ route('transports.show', $t) }}">
            <td><a href="{{ route('transports.show', $t) }}">{{ $t->libelleNumero() }}</a></td><td>{{ $t->type->libelle }}</td><td>@date($t->date_signature)</td>
            <td>{{ $t->operateur?->raison_sociale }}</td><td>{{ $t->dossierSource?->reference }}</td>
            <td>{{ $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') }}</td>
            <td><x-badge-statut :statut="$t->statut" /></td>
            <td>@date($t->date_expiration)@if ($t->estExpire()) <span class="badge text-bg-danger">expirée</span>@endif</td>
            <td>{{ $t->source->libelle() }}</td>
            <td class="text-end text-nowrap actions-ligne">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('transports.show', $t) }}" title="Ouvrir"><i class="fas fa-eye"></i></a>
                @can('update', $t)<a class="btn btn-sm btn-outline-primary" href="{{ route('transports.edit', $t) }}" title="Modifier"><i class="fas fa-pen"></i></a>@endcan
                @can('imprimer', $t)<a class="btn btn-sm btn-outline-secondary" href="{{ route('transports.show', $t) }}" title="Imprimer ou réimprimer"><i class="fas fa-print"></i></a>@endcan
                @can('create', \App\Models\Transport::class)<button class="btn btn-sm btn-outline-secondary" data-action-url="{{ route('transports.dupliquer', $t) }}" title="Dupliquer en brouillon"><i class="fas fa-copy"></i></button>@endcan
                @can('annuler', $t)<button class="btn btn-sm btn-outline-danger" title="Annuler" data-action-url="{{ route('dossiers.annuler', ['transport', $t->id]) }}" data-motif="Motif de l’annulation" data-confirmer="Annuler {{ $t->numero_complet }} ?"><i class="fas fa-ban"></i></button>@endcan
            </td>
        </tr>
    @endforeach
</x-table-drf>
