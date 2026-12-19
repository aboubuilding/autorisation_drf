<x-table-drf :actions="false" :lignes="$cumuls">
    <x-slot:entetes><th>Produit</th><th class="text-end">Total autorisé</th><th class="text-end">Déjà transporté (avant)</th><th class="text-end">Ce transport</th><th class="text-end">Restant (après)</th></x-slot:entetes>
    @foreach ($cumuls as $c)
        <tr><td>{{ $c['produit']->libelle_court }}</td><td class="text-end">@nombre($c['total'])</td><td class="text-end">@nombre($c['deja'])</td>
            <td class="text-end">@nombre($c['quantite'])</td><td class="text-end {{ $c['restant'] < 0 ? 'text-danger fw-bold' : '' }}">@nombre($c['restant'])</td></tr>
    @endforeach
</x-table-drf>
