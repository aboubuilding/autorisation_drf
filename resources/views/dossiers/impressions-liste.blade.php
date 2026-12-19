<x-table-drf :lignes="$lignes">
    <x-slot:entetes><th>Numéro</th><th>Type</th><th>Signature</th><th>Expiration</th><th class="text-end">Impressions</th><th>Dernière</th><th>Archivage</th><th class="text-end">Actions</th></x-slot:entetes>
    @foreach ($lignes as $d)
        @php $url = route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d); @endphp
        <tr data-href="{{ $url }}">
            <td>{{ $d->numero_complet }}</td><td>{{ $d->type->libelle }}</td><td>@date($d->date_signature)</td><td>@date($d->date_expiration)</td>
            <td class="text-end">{{ $d->nb_impressions }}</td><td>{{ \App\Support\Format::dateHeure($d->derniere_impression_le) }}</td>
            <td><span class="badge text-bg-{{ $d->chemin_archive ? 'success' : 'warning' }}">{{ $d->chemin_archive ? 'archivé' : 'en attente' }}</span></td>
            <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ $url }}"><i class="fas fa-print"></i> Ouvrir</a></td>
        </tr>
    @endforeach
</x-table-drf>
