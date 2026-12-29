{{-- Quota d'une autorisation citée (coupe ou importation) : résumé et lien vers son suivi --}}
@php $pc = $citee->taux(); @endphp
<div class="quota-cite mb-2">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <span class="badge text-bg-{{ $citee->couleurQuota() }}">{{ $citee->libelleQuota() }}</span>
        <span class="sous-texte">Autorisé : {{ $citee->quantite_autorisee !== null ? \App\Support\Format::nombre($citee->quantite_autorisee) : 'non indiqué' }}
            · transporté : @nombre($citee->quantite_transportee)
            · restant : {{ $citee->quantite_restante !== null ? \App\Support\Format::nombre($citee->quantite_restante) : '—' }}</span>
    </div>
    @if ($pc !== null)<div class="jauge" title="{{ $pc }} % transporté"><span style="width: {{ min(100, $pc) }}%"></span></div>@endif
    <a class="small" href="{{ route('citees.show', $citee) }}"><i class="fas fa-list-check"></i> Suivi du quota : {{ $citee->nb_transports }} autorisation{{ $citee->nb_transports > 1 ? 's' : '' }} de transport liée{{ $citee->nb_transports > 1 ? 's' : '' }}</a>
</div>
