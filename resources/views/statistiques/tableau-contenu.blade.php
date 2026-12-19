@php
    $detail = fn (array $plus = []) => route('transports.index', array_filter(['type' => $filtres['type'] ?? null, 'operateur' => $filtres['operateur'] ?? null,
        'source' => $filtres['source'] ?? null, 'du' => $filtres['du'] ?? null, 'au' => $filtres['au'] ?? null]) + $plus);
@endphp
<div class="row g-3 mb-3">
    <div class="col-md-3"><x-carte-kpi libelle="Autorisations validées" :valeur="$total" icone="fa-stamp" :href="$detail()" :detail="isset($comparaison) ? 'période comparée : '.$comparaison['total'] : null" /></div>
    @foreach (\App\Enums\SourceDonnee::cases() as $s)
        <div class="col-md-3"><x-carte-kpi :libelle="$s->libelle()" :valeur="$sources[$s->value] ?? 0" icone="fa-database" :href="$detail(['source' => $s->value])" /></div>
    @endforeach
</div>
<div class="row">
    <div class="col-xl-7"><x-carte titre="Évolution par mois"><div data-graphique="colonnes" data-serie="{{ json_encode($mois->map(fn ($m) => [$m->mois, (int) $m->nombre])->values()) }}" data-nom="Autorisations"></div></x-carte></div>
    <div class="col-xl-5"><x-carte titre="Répartition par source"><div data-graphique="anneau" data-serie="{{ json_encode(collect($sources)->map(fn ($n, $k) => [\App\Enums\SourceDonnee::from($k)->libelle(), $n])->values()) }}"></div></x-carte></div>
    <div class="col-xl-6"><x-carte titre="Quantités par produit">
        <div data-graphique="barres" data-serie="{{ json_encode($produits->map(fn ($p) => [$p->libelle, (int) $p->quantite])->values()) }}" data-nom="Quantité"></div>
        <x-table-drf :actions="false" :lignes="$produits">
            <x-slot:entetes><th>Produit</th><th class="text-end">Quantité</th>@isset($comparaison)<th class="text-end">Période comparée</th><th class="text-end">Écart</th>@endisset</x-slot:entetes>
            @foreach ($produits as $p)
                @php $autre = isset($comparaison) ? (int) ($comparaison['produits'][$p->id]->quantite ?? 0) : null; @endphp
                <tr><td><a href="{{ $detail(['produit' => $p->id]) }}">{{ $p->libelle }}</a></td><td class="text-end">@nombre($p->quantite)</td>
                    @isset($comparaison)<td class="text-end">@nombre($autre)</td><td class="text-end">@nombre($p->quantite - $autre)</td>@endisset</tr>
            @endforeach
        </x-table-drf>
    </x-carte></div>
    <div class="col-xl-6">
        <x-carte titre="Opérateurs les plus actifs">
            <x-table-drf :actions="false" :lignes="$operateurs">
                <x-slot:entetes><th>Opérateur</th><th class="text-end">Autorisations</th><th class="text-end">Quantité</th></x-slot:entetes>
                @foreach ($operateurs as $o)<tr><td><a href="{{ $detail(['operateur' => $o->id]) }}">{{ $o->libelle }}</a></td><td class="text-end">{{ $o->nombre }}</td><td class="text-end">@nombre($o->quantite)</td></tr>@endforeach
            </x-table-drf>
        </x-carte>
        <x-carte titre="Itinéraires les plus utilisés">
            <x-table-drf :actions="false" :lignes="$itineraires">
                <x-slot:entetes><th>Itinéraire</th><th class="text-end">Autorisations</th></x-slot:entetes>
                @foreach ($itineraires as $i)<tr><td>{{ $i->libelle }}</td><td class="text-end">{{ $i->nombre }}</td></tr>@endforeach
            </x-table-drf>
        </x-carte>
    </div>
</div>
