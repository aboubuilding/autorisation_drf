<x-table-drf :lignes="$lignes">
    <x-slot:entetes>
        <th><x-tri cle="reference">Référence</x-tri> · <x-tri cle="date">Date</x-tri></th><th>Opérateur</th>
        <th class="text-end">Autorisé · Transporté</th><th class="text-end"><x-tri cle="restant">Restant</x-tri></th>
        <th><x-tri cle="statut">Statut</x-tri></th><th class="text-end">Actions</th>
    </x-slot:entetes>
    @foreach ($lignes as $s)
        <tr data-href="{{ route('sources.show', $s) }}">
            <td><a href="{{ route('sources.show', $s) }}">{{ $s->reference }}</a><div class="sous-texte">@date($s->date_autorisation) · {{ $s->type->libelle }}</div></td>
            <td>{{ $s->operateur->raison_sociale }}<div class="sous-texte">{{ $s->provenance ?: '—' }}</div></td>
            <td class="text-end">@nombre($s->total) · @nombre($s->transporte)</td><td class="text-end">@nombre($s->restant)
                @php $pc = $s->total > 0 ? min(100, round($s->transporte * 100 / $s->total)) : 0; @endphp
                <div class="jauge mt-1" title="{{ $pc }} % consommé"><span style="width: {{ $pc }}%"></span></div><div class="sous-texte">{{ $pc }} % consommé</div></td>
            <td><x-badge-statut :statut="$s->statut" /><div class="sous-texte">{{ $s->source->libelle() }} · {{ $s->transports_count }} transport(s)</div></td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('sources.show', $s) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                    @can('update', $s) @if ($s->statut->value !== 'annulee')<li><button type="button" class="dropdown-item text-danger" data-action-url="{{ route('sources.annuler', $s) }}" data-motif="Motif de l’annulation"><i class="fas fa-ban fa-fw me-2"></i>Annuler</button></li>@endif @endcan
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
