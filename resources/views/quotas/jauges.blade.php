<x-table-drf :actions="false" :lignes="$situation">
    <x-slot:entetes><th>Produit</th><th class="text-end">Autorisé</th><th class="text-end">Transporté</th><th class="text-end">Restant</th><th>Consommation</th></x-slot:entetes>
    @foreach ($situation as $p)
        @php
            $pc = $p['total'] > 0 ? round($p['deja'] * 100 / $p['total']) : 0;
            $mode = \App\Models\Parametre::valeur('seuil_alerte_mode', 'pourcentage');
            $seuil = (float) \App\Models\Parametre::valeur('seuil_alerte_quota', 10);
            $alerte = $mode === 'quantite' ? $p['restant'] <= $seuil : $p['restant'] <= $p['total'] * $seuil / 100;
        @endphp
        <tr>
            <td>{{ $p['produit']->libelle_court }}</td><td class="text-end">@nombre($p['total'])</td><td class="text-end">@nombre($p['deja'])</td>
            <td class="text-end">@nombre($p['restant'])</td>
            <td style="min-width: 180px"><div class="jauge {{ $alerte ? 'alerte' : '' }}"><span style="width: {{ min(100, $pc) }}%"></span></div>
                <span class="form-text">{{ $pc }} %{{ $alerte ? ' — sous le seuil d’alerte' : '' }}</span></td>
        </tr>
    @endforeach
</x-table-drf>
