<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Enums\StatutDossier::cases() as $s)
        <a class="badge text-bg-{{ $s->couleur() }} text-decoration-none" href="{{ route('transports.index', ['statut' => $s->value] + request()->except('statut', 'page')) }}">{{ $s->libelle() }} : {{ $compteurs[$s->value] }}</a>
    @endforeach
    <a class="badge text-bg-secondary text-decoration-none" href="{{ route('transports.index', ['origine' => 'drive'] + request()->except('statut', 'origine', 'page')) }}"><i class="fas fa-folder-open"></i> Lus dans le Drive : {{ \App\Support\Format::nombre($drive) }}</a>
</div>
<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro</x-tri></th><th><x-tri cle="date">Signature</x-tri> · <x-tri cle="expiration">Expiration</x-tri></th><th>Opérateur · produits</th>
        <th>Liée à</th><th><x-tri cle="statut">Statut</x-tri></th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $t)
        @if ($t instanceof \App\Models\TransportHistorique)
        {{-- Acte lu dans le Drive (DRF TRANSPORT) --}}
        <tr data-href="{{ route('transports-historiques.show', $t) }}">
            <td><a href="{{ route('transports-historiques.show', $t) }}">{{ $t->numero ?: 'Sans numéro' }}</a><div class="sous-texte">{{ $t->type?->libelle ?? 'Autorisation de transport' }}</div></td>
            <td>{{ $t->date_signature ? \App\Support\Format::date($t->date_signature) : ($t->annee ?? '—') }}<div class="sous-texte">@if (! $t->date_signature && $t->date_reference)pièce du @date($t->date_reference)@endif</div></td>
            <td>{{ \Illuminate\Support\Str::limit($t->beneficiaire, 60) }}<div class="sous-texte">{{ collect($t->produits ?? [])->filter(fn ($p) => ($p['quantite'] ?? 0) > 0)->map(fn ($p) => \App\Support\Format::nombre($p['quantite']).' '.($p['libelle'] ?? $p['famille'] ?? ''))->take(4)->implode(', ') }}@if ($t->localite) · {{ $t->localite }}@endif</div></td>
            <td>@include('transports._liee')</td>
            <td>@if ($t->valide)<span class="badge text-bg-success">Valide</span>@else<span class="badge text-bg-danger">Invalidé</span>@endif<div class="sous-texte"><i class="fas fa-folder-open"></i> Lu dans le Drive</div></td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('transports-historiques.show', $t) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir et prévisualiser</a></li>
                    <li><a class="dropdown-item" href="{{ route('transports-historiques.fichier', $t->fichier_id) }}"><i class="fas fa-download fa-fw me-2"></i>Télécharger le fichier</a></li>
                    @can('document.invalider')
                        @if ($t->valide)<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('transports-historiques.invalider', $t) }}" data-motif="Motif de l’invalidation" data-confirmer="Invalider cet acte ?"><i class="fas fa-circle-xmark fa-fw me-2"></i>Invalider</button></li>
                        @else<li><button type="button" class="dropdown-item" data-action-url="{{ route('transports-historiques.retablir', $t) }}" data-motif="Motif du rétablissement (facultatif)" data-motif-facultatif="1" data-confirmer="Rétablir cet acte ?"><i class="fas fa-rotate-left fa-fw me-2"></i>Rétablir</button></li>@endif
                    @endcan
                </x-actions>
            </td>
        </tr>
        @continue
        @endif
        <tr data-href="{{ route('transports.show', $t) }}">
            <td><a href="{{ route('transports.show', $t) }}">{{ $t->libelleNumero() }}</a><div class="sous-texte">{{ $t->type->libelle }}</div></td>
            <td>@date($t->date_signature)<div class="sous-texte">Expire : @date($t->date_expiration)@if ($t->estExpire()) <span class="badge text-bg-danger">expirée</span>@endif</div></td>
            <td>{{ $t->operateur?->raison_sociale }}<div class="sous-texte">{{ $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') }}</div></td>
            <td>@include('transports._liee')</td>
            <td><x-badge-statut :statut="$t->statut" /> <x-badge-decision :dossier="$t" /><div class="sous-texte">{{ $t->source->libelle() }}</div></td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('transports.show', $t) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                    <li><a class="dropdown-item" href="{{ route('dossiers.pdf', ['transport', $t->id]) }}?telecharger=1"><i class="fas fa-download fa-fw me-2"></i>Télécharger le PDF</a></li>
                    @can('decider', $t)
                        @if ($t->dossier_valide !== true)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.decision', ['transport', $t->id]) }}?valide=1" data-confirmer="Le dossier a été validé ?"><i class="fas fa-check fa-fw me-2"></i>Dossier validé</button></li>@endif
                        @if ($t->dossier_valide !== false)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.decision', ['transport', $t->id]) }}?valide=0" data-confirmer="Le dossier n’a pas été validé ?"><i class="fas fa-xmark fa-fw me-2"></i>Non validé</button></li>@endif
                    @endcan
                    @can('invalider', $t)<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('dossiers.invalider', ['transport', $t->id]) }}" data-motif="Motif de l’invalidation" data-confirmer="Invalider {{ $t->libelle_numero }} ?"><i class="fas fa-circle-xmark fa-fw me-2"></i>Invalider</button></li>@endcan
                    @can('retablir', $t)<li><button type="button" class="dropdown-item" data-action-url="{{ route('dossiers.retablir', ['transport', $t->id]) }}" data-motif="Motif du rétablissement (facultatif)" data-motif-facultatif="1" data-confirmer="Rétablir {{ $t->libelle_numero }} ?"><i class="fas fa-rotate-left fa-fw me-2"></i>Rétablir</button></li>@endcan
                    @can('update', $t)<li><a class="dropdown-item" href="{{ route('transports.edit', $t) }}"><i class="fas fa-pen fa-fw me-2"></i>Modifier</a></li>@endcan
                    @can('imprimer', $t)<li><a class="dropdown-item" href="{{ route('transports.show', $t) }}"><i class="fas fa-print fa-fw me-2"></i>Imprimer ou réimprimer</a></li>@endcan
                    @can('create', \App\Models\Transport::class)<li><button type="button" class="dropdown-item" data-action-url="{{ route('transports.dupliquer', $t) }}"><i class="fas fa-copy fa-fw me-2"></i>Dupliquer en brouillon</button></li>@endcan
                    @can('annuler', $t)<li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('dossiers.annuler', ['transport', $t->id]) }}" data-motif="Motif de l’annulation" data-confirmer="Annuler {{ $t->libelle_numero }} ?"><i class="fas fa-ban fa-fw me-2"></i>Annuler</button></li>@endcan
                    @if ($t->statut->value !== 'brouillon')@can('delete', $t)<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('dossiers.supprimer', ['transport', $t->id]) }}" data-methode="DELETE" data-motif="Motif de la suppression" data-confirmer="Supprimer {{ $t->libelle_numero }} ? Les quantités reviendront en stock."><i class="fas fa-trash fa-fw me-2"></i>Supprimer</button></li>@endcan @endif
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
