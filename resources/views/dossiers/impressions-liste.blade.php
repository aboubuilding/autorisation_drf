<x-table-drf :lignes="$lignes">
    <x-slot:entetes><th>Numéro</th><th>Signature · Expiration</th><th>Impressions</th><th>Archivage</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $d)
        @php $url = route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d); @endphp
        <tr data-href="{{ $url }}">
            <td>{{ $d->libelle_numero }}<div class="sous-texte">{{ $d->type->libelle }}</div></td><td>@date($d->date_signature)<div class="sous-texte">Expire : @date($d->date_expiration)</div></td>
            <td>{{ $d->nb_impressions }}<div class="sous-texte">{{ \App\Support\Format::dateHeure($d->derniere_impression_le) }}</div></td>
            <td><span class="badge text-bg-{{ $d->chemin_archive ? 'success' : 'warning' }}">{{ $d->chemin_archive ? 'archivé' : 'en attente' }}</span></td>
            <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ $url }}"><i class="fas fa-print fa-fw me-2"></i>Ouvrir et imprimer</a></li>
                    <li><a class="dropdown-item" href="{{ route('dossiers.pdf', [$d->famille(), $d->id]) }}?telecharger=1"><i class="fas fa-download fa-fw me-2"></i>Télécharger le PDF</a></li>
                </x-actions>
            </td>
        </tr>
    @endforeach
</x-table-drf>
