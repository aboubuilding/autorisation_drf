<div class="d-flex flex-wrap gap-2 mb-2">
    @foreach (\App\Models\AutorisationCitee::QUOTAS as $code => $libelle)
        <a class="badge text-bg-{{ \App\Models\AutorisationCitee::COULEURS[$code] }} text-decoration-none" href="{{ route('citees.index', ['quota' => $code] + request()->except('quota', 'page') + ['nature' => $nature]) }}">{{ $libelle }} : {{ \App\Support\Format::nombre($compteurs[$code] ?? 0) }}</a>
    @endforeach
</div>
<x-table-drf :lignes="$lignes" vide="Aucune autorisation citée ne correspond.">
    <x-slot:entetes>
        <th><x-tri cle="numero">Numéro</x-tri> · <x-tri cle="date">Date</x-tri></th><th>{{ $nature === 'coupe' ? 'Bénéficiaire' : 'Opérateur' }}</th>
        <th class="text-end">Autorisé · Transporté</th><th class="text-end"><x-tri cle="restant">Restant</x-tri></th><th>Quota</th>
        <th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $c)
        <tr data-href="{{ route('citees.show', $c) }}">
            <td><a href="{{ route('citees.show', $c) }}">{{ $c->libelleNumero() }}</a><div class="sous-texte">{{ $c->date_autorisation ? \App\Support\Format::date($c->date_autorisation) : 'Date non citée' }}@if ($c->type) · {{ $c->type->libelle }}@endif</div></td>
            <td>{{ \Illuminate\Support\Str::limit($c->beneficiaire, 60) ?: '—' }}
                <div class="sous-texte">@if ($c->coupe)<i class="fas fa-file-lines"></i> Acte de coupe dans l’application @else Seulement cité par les transports @endif</div></td>
            <td class="text-end">{{ $c->quantite_autorisee !== null ? \App\Support\Format::nombre($c->quantite_autorisee) : '—' }} · @nombre($c->quantite_transportee)</td>
            <td class="text-end">{{ $c->quantite_restante !== null ? \App\Support\Format::nombre($c->quantite_restante) : '—' }}
                @if (($pc = $c->taux()) !== null)<div class="jauge mt-1" title="{{ $pc }} % transporté"><span style="width: {{ min(100, $pc) }}%"></span></div>@endif</td>
            <td><span class="badge text-bg-{{ $c->couleurQuota() }}">{{ $c->libelleQuota() }}</span><div class="sous-texte">{{ $c->nb_transports }} transport(s)</div></td>
            <td class="text-end"><x-actions>
                <li><a class="dropdown-item" href="{{ route('citees.show', $c) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                @if ($c->coupe)<li><a class="dropdown-item" href="{{ route('coupes.show', $c->coupe) }}"><i class="fas fa-tree fa-fw me-2"></i>Voir l’acte de coupe</a></li>@endif
            </x-actions></td>
        </tr>
    @endforeach
</x-table-drf>
