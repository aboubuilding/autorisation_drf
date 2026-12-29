{{-- Autorisation de coupe ou d'importation liée à une autorisation de transport, et quittance --}}
@if ($t instanceof \App\Models\TransportHistorique)
    @forelse ($t->citees->sortBy('nature') as $c)
        <div>
            {{ $c->nature === 'coupe' ? 'Coupe' : 'Importation' }}
            @if ($c->nature === 'coupe' && $c->coupe)
                <a href="{{ route('coupes.show', $c->coupe) }}" title="Voir l’autorisation de coupe">{{ $c->reference() }}</a>
            @elseif ($c->nature === 'importation')
                <a href="{{ route('citees.show', $c) }}" title="Importation reconstituée depuis le Drive">{{ $c->reference() }}</a>
            @else
                {{ $c->reference() }}
            @endif
        </div>
    @empty
        <span class="sous-texte">{{ $t->libelleCategorie() }}</span>
    @endforelse
    <div class="sous-texte">{{ $t->quittance_numero ? 'Quittance N° '.$t->quittance_numero.($t->quittance_date ? ' du '.\App\Support\Format::date($t->quittance_date) : '') : 'Sans quittance citée' }}</div>
@else
    @if ($t->dossierSource)
        <div>Importation <a href="{{ route('sources.show', $t->dossierSource) }}">{{ $t->dossierSource->reference }}</a></div>
    @else
        <span class="sous-texte">—</span>
    @endif
    <div class="sous-texte">{{ $t->quittance ? 'Quittance N° '.$t->quittance->numero.' du '.\App\Support\Format::date($t->quittance->date_quittance) : 'Sans quittance' }}</div>
@endif
