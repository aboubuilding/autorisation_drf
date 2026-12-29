@php
    use App\Support\Format;
    // Listes détaillées : mêmes filtres, dates de signature
    $detail = fn (string $route, array $plus = []) => route($route, array_filter(['type' => $filtres['type'] ?? null, 'operateur' => $filtres['operateur'] ?? null,
        'source' => $filtres['source'] ?? null, 'du' => $filtres['du'] ?? null, 'au' => $filtres['au'] ?? null]) + $plus);
    $valides = $evolution['totaux']['transport'] + $evolution['totaux']['coupe'];
    $ecart = $precedent === null ? null : $valides - $precedent;
    $barres = fn ($lignes) => collect($lignes)->map(fn ($l) => (object) $l);
@endphp

<h2 class="periode-titre">{{ $filtres['libelle'] ?? 'Toutes les dates' }}</h2>

<div class="row g-3 mb-3">
    <div class="col-xl-4">
        <section class="card drf-carte bilan h-100"><div class="card-body">
            <div class="bilan-libelle">Autorisations validées</div>
            <div class="bilan-total">{{ Format::nombre($valides) }}</div>
            @if ($ecart !== null)
                <div class="bilan-ecart">
                    <i class="fas {{ $ecart > 0 ? 'fa-arrow-up' : ($ecart < 0 ? 'fa-arrow-down' : 'fa-equals') }}"></i>
                    {{ $ecart === 0 ? 'Comme' : ($ecart > 0 ? '+'.Format::nombre($ecart) : '−'.Format::nombre(-$ecart)).' par rapport à' }}
                    {{ $filtres['libelle_precedent'] }} ({{ Format::nombre($precedent) }})
                </div>
            @endif
            <dl class="bilan-familles">
                <div><dt><i class="puce puce-transport"></i> Transport</dt><dd><a href="{{ $detail('transports.index') }}">{{ Format::nombre($evolution['totaux']['transport']) }}</a></dd></div>
                <div><dt><i class="puce puce-coupe"></i> Coupe et dégagement</dt><dd><a href="{{ $detail('coupes.index') }}">{{ Format::nombre($evolution['totaux']['coupe']) }}</a></dd></div>
            </dl>
            <p class="form-text mb-0">Comptées d’après la date de signature{{ $drive ? ' ; les transports comprennent '.Format::nombre($drive).' acte(s) lus dans le Drive (date de l’acte ou de la pièce citée, à défaut son année)' : '' }}.</p>
        </div></section>
    </div>
    <div class="col-xl-8">
        <x-carte :titre="'Actes validés par '.$evolution['pas']" class="h-100">
            <div data-graphique="empile" data-serie="{{ json_encode($valides ? $evolution : []) }}"></div>
            @if (($evolution['sans_date'] ?? 0) > 0)<p class="form-text mb-0">{{ Format::nombre($evolution['sans_date']) }} acte(s) de transport du Drive ne portent qu’une année : ils sont comptés dans le total, pas sur la courbe.</p>@endif
        </x-carte>
    </div>
</div>

<x-carte titre="Ce qui a été fait" icone="fa-list-check">
    <div class="activite">
        @foreach (['saisis' => ['Saisis', 'fa-pen'], 'repris' => ['Repris du Drive', 'fa-folder-open'], 'etablis' => ['Établis', 'fa-stamp'],
            'imprimes' => ['Imprimés', 'fa-print'], 'annules' => ['Annulés', 'fa-ban'], 'en_attente' => ['En attente de décision', 'fa-hourglass-half'],
            'non_valides' => ['Non validés', 'fa-xmark']] as $cle => [$libelle, $icone])
            <div><i class="fas {{ $icone }}"></i><strong>{{ Format::nombre($activite[$cle]) }}</strong><span>{{ $libelle }}</span></div>
        @endforeach
    </div>
    <p class="form-text mb-0">Saisies, reprises, établissements, dernières impressions et annulations : date de l’opération. Attente et non validés : date de signature. Un document repris est établi à la date de son acte.</p>
</x-carte>

@php $sansTransport = $total === 0; @endphp
<div class="row g-3">
    <div class="{{ $sansTransport ? 'col-12' : 'col-xl-6' }}">
        <h3 class="famille-titre"><i class="puce puce-transport"></i> Transport</h3>
        @if ($sansTransport)
            <x-carte><p class="drf-vide mb-0">Aucun transport validé sur la période.</p></x-carte>
        @else
        @if ($produits->isNotEmpty())
        <x-carte titre="Quantités par produit (transports saisis)">
            <x-barres :lignes="$produits->map(fn ($p) => (object) ['libelle' => $p->libelle, 'valeur' => (int) $p->quantite,
                'lien' => $detail('transports.index', ['produit' => $p->id]),
                'note' => isset($comparaison) ? 'avant : '.Format::nombre($comparaison['produits'][$p->id]->quantite ?? 0) : null])" />
        </x-carte>
        @endif
        @if (! empty($produitsDrive) && $produitsDrive->isNotEmpty())
        <x-carte titre="Quantités par famille de produits (actes du Drive)">
            <x-barres :lignes="$produitsDrive->map(fn ($p) => (object) ['libelle' => $p->libelle, 'valeur' => $p->quantite,
                'lien' => $detail('transports.index', ['origine' => 'drive']), 'note' => Format::nombre($p->nombre).' ligne(s) de produit'])" />
        </x-carte>
        @endif
        <x-carte titre="Opérateurs les plus actifs">
            <x-barres :lignes="$operateurs->map(fn ($o) => (object) ['libelle' => $o->libelle, 'valeur' => (int) $o->nombre,
                'lien' => $detail('transports.index', ['operateur' => $o->id ?? $o->libelle]), 'note' => Format::nombre($o->quantite).' unités'])" />
        </x-carte>
        <x-carte titre="Itinéraires les plus utilisés">
            <x-barres :lignes="$itineraires->map(fn ($i) => (object) ['libelle' => $i->libelle, 'valeur' => (int) $i->nombre, 'lien' => null, 'note' => null])" />
        </x-carte>
        <x-carte titre="Origine des transports">
            <x-barres :lignes="collect(\App\Enums\SourceDonnee::cases())->map(fn ($s) => (object) ['libelle' => $s->libelle(), 'valeur' => (int) ($sources[$s->value] ?? 0),
                'lien' => $detail('transports.index', ['source' => $s->value]), 'note' => null])
                ->push((object) ['libelle' => 'Lus dans le Drive', 'valeur' => (int) ($sources['drive'] ?? 0), 'lien' => $detail('transports.index', ['origine' => 'drive']), 'note' => null])
                ->filter(fn ($l) => $l->valeur > 0)" />
        </x-carte>
        @if (! empty($liens) && ($sources['drive'] ?? 0) > 0)
        <x-carte titre="Autorisations liées (actes du Drive)">
            @php $nDrive = max(1, (int) $sources['drive']); $pc = fn ($n) => round(100 * $n / $nDrive).' % des actes du Drive'; @endphp
            <x-barres :lignes="collect([
                (object) ['libelle' => 'Liés à une autorisation de coupe', 'valeur' => $liens['coupe'], 'lien' => $detail('transports.index', ['origine' => 'drive', 'liee' => 'coupe']), 'note' => $pc($liens['coupe'])],
                (object) ['libelle' => 'Liés à une autorisation d’importation', 'valeur' => $liens['importation'], 'lien' => $detail('transports.index', ['origine' => 'drive', 'liee' => 'importation']), 'note' => $pc($liens['importation'])],
                (object) ['libelle' => 'Sans autorisation citée (constat, enlèvement, vente…)', 'valeur' => $liens['aucune'], 'lien' => $detail('transports.index', ['origine' => 'drive', 'liee' => 'aucune']), 'note' => $pc($liens['aucune'])],
                (object) ['libelle' => 'Avec une quittance citée', 'valeur' => $liens['quittance'], 'lien' => null, 'note' => $pc($liens['quittance'])],
            ])->filter(fn ($l) => $l->valeur > 0)" />
        </x-carte>
        @endif
        @endif
        @include('statistiques.quotas', ['nature' => 'importation', 'titre' => 'Quotas des importations reconstituées', 'couleur' => null])
    </div>
    <div class="{{ $sansTransport ? 'col-12' : 'col-xl-6' }}">
        <h3 class="famille-titre"><i class="puce puce-coupe"></i> Coupe et dégagement</h3>
        <div class="row g-2 mb-3">
            @foreach (['pieds' => ['Pieds', 0], 'volume' => ['Volume (m³)', 3], 'superficie' => ['Superficie (ha)', 2]] as $cle => [$libelle, $decimales])
                <div class="col-sm-4"><div class="mesure"><span>{{ $libelle }}</span><strong>{{ Format::nombre($coupes['total'][$cle], $decimales) }}</strong></div></div>
            @endforeach
        </div>
        @include('statistiques.quotas', ['nature' => 'coupe', 'titre' => 'Quotas des coupes citées par les transports', 'couleur' => 'coupe'])
        @foreach (['types' => 'Par type d’acte', 'regions' => 'Par région', 'prefectures' => 'Par préfecture'] as $cle => $titre)
            <x-carte :titre="$titre">
                <x-barres :couleur="'coupe'" :lignes="$barres($coupes[$cle])->map(fn ($l) => (object) ['libelle' => $l->libelle, 'valeur' => $l->nombre, 'lien' => null,
                    'note' => Format::nombre($l->pieds).' pieds · '.Format::nombre($l->volume, 3).' m³ · '.Format::nombre($l->superficie, 2).' ha'])" />
            </x-carte>
        @endforeach
    </div>
</div>

<x-carte titre="Tous les dossiers traités" icone="fa-clock-rotate-left">
    <x-table-drf :lignes="$journal" vide="Rien n’a été fait sur cette période.">
        <x-slot:entetes><th>Date</th><th>Dossier</th><th>Opérateur ou bénéficiaire</th><th>Opération</th><th>État</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($journal as $l)
            @php $d = $l['dossier']; $fiche = route($l['famille'] === 'transport' ? 'transports.show' : 'coupes.show', $d); @endphp
            <tr data-href="{{ $fiche }}">
                <td>{{ $l['date']->format('d/m/Y') }}<div class="sous-texte">{{ $l['date']->format('H:i') }}</div></td>
                <td><a href="{{ $fiche }}">{{ $d->libelleNumero() }}</a><div class="sous-texte">{{ $d->type->libelle }}</div></td>
                <td>{{ $d->beneficiairePrincipal()?->raison_sociale }}</td>
                <td>{{ $l['operation'] }}</td>
                <td><span class="badge text-bg-{{ $d->statut->couleur() }}">{{ $d->statut->libelle() }}</span> <x-badge-decision :dossier="$d" /></td>
                <td class="text-end"><x-actions><li><a class="dropdown-item" href="{{ $fiche }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir la fiche</a></li></x-actions></td>
            </tr>
        @endforeach
    </x-table-drf>
</x-carte>
