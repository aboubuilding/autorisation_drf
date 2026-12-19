@forelse ($lignes as $s)
    <x-carte :titre="$s->reference.' — '.$s->operateur->raison_sociale.' — '.$s->type->libelle">
        <x-slot:actions>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('sources.show', $s) }}">Fiche</a>
                @can('brouillon.gerer')<a class="btn btn-sm btn-primary" href="{{ route('transports.create', ['source' => $s->id]) }}">Créer un transport</a>@endcan
                <a class="btn btn-sm btn-outline-success" href="{{ route('quotas.releve', $s) }}">Excel</a>
                <a class="btn btn-sm btn-outline-danger" href="{{ route('quotas.releve', [$s, 'format' => 'pdf']) }}">PDF</a>
            </div>
        </x-slot:actions>
        @include('quotas.jauges', ['situation' => $situations[$s->id]])
        <details>
            <summary>Transports de l’importation ({{ $s->transports->count() }})</summary>
            <ul class="list-unstyled mt-2">
                @foreach ($s->transports->sortByDesc('id') as $t)
                    <li><a href="{{ route('transports.show', $t) }}">{{ $t->libelleNumero() }}</a> — @date($t->date_signature) —
                        {{ $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') }}
                        <x-badge-statut :statut="$t->statut" /></li>
                @endforeach
            </ul>
        </details>
    </x-carte>
@empty
    <x-carte><p class="drf-vide">Aucune importation ouverte.</p></x-carte>
@endforelse
{{ $lignes->links() }}
