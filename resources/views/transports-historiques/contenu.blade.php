@php
    use App\Models\TransportHistorique as TH;
    use App\Support\Format;
    $f = $etat['fichiers'];
    $filtre = fn (array $plus) => route('transports-historiques.index', array_merge(request()->except('page'), $plus));
    $barres = fn ($lignes, callable $libelle, string $cle) => collect($lignes)->map(fn ($n, $k) => (object) ['libelle' => $libelle($k), 'valeur' => (int) $n,
        'lien' => $k === '' || $k === null ? null : $filtre([$cle => $k]), 'note' => null])->values();
@endphp

<div class="alert alert-light border d-flex flex-wrap gap-3 align-items-center">
    <i class="fas fa-folder-tree"></i>
    <span><strong>Dossier lu :</strong> {{ $etat['racine'] ?? 'non renseigné (Administration, Paramètres)' }}</span>
    <span>{{ Format::nombre($etat['copies']) }} exemplaire(s), {{ Format::nombre($f->sum()) }} fichier(s) distinct(s)</span>
    <span>lus : {{ Format::nombre($f['lu'] ?? 0) }} · à lire : {{ Format::nombre($f['a_lire'] ?? 0) }} · autres documents : {{ Format::nombre($f['sans_transport'] ?? 0) }}
        · illisibles : {{ Format::nombre(($f['illisible'] ?? 0) + ($f['non_lu'] ?? 0)) }}</span>
    <span>rangés par année : {{ Format::nombre($etat['ranges']) }}</span>
    @if ($etat['derniere'])<span class="sous-texte">dernière vérification : {{ Format::dateHeure($etat['derniere']) }}</span>@endif
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Autorisations relevées" :valeur="Format::nombre($total)" icone="fa-file-lines" detail="doublons exclus" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Produits transportés" :valeur="Format::nombre($produits)" icone="fa-boxes-stacked" detail="pièces, hors volumes" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Bénéficiaires" :valeur="Format::nombre($beneficiaires)" icone="fa-user" /></div>
    <div class="col-6 col-lg-3"><x-carte-kpi libelle="Doublons écartés" :valeur="Format::nombre($etat['actes']['doublon'] ?? 0)" icone="fa-clone" :detail="'incomplets : '.Format::nombre($etat['actes']['incomplet'] ?? 0)" /></div>
</div>

<div class="row g-3">
    <div class="col-xl-8"><x-carte titre="Autorisations par année" class="h-100">
        <div data-graphique="colonnes" data-nom="Autorisations" data-serie="{{ json_encode($parAnnee->map(fn ($n, $a) => [$a ?: 'Sans année', (int) $n])->values()) }}"></div>
        <p class="form-text mb-0">Le numéro et la date sont rarement portés sur les fichiers Word (ils étaient écrits à la main). L’année est alors celle de la pièce la plus récente citée (quittance, constat…),
            à défaut la date d’enregistrement du fichier : {{ $parSource->map(fn ($n, $s) => Format::nombre($n).' d’après '.(TH::SOURCES_ANNEE[$s] ?? 'aucune source'))->implode(', ') }}.</p>
    </x-carte></div>
    <div class="col-xl-4"><x-carte titre="Origine des produits" class="h-100">
        <x-barres :lignes="$barres($parCategorie, fn ($k) => TH::CATEGORIES[$k] ?? $k, 'categorie')" />
    </x-carte></div>
    <div class="col-xl-4"><x-carte titre="Produits transportés">
        <x-barres :lignes="$familles->map(fn ($l) => (object) ['libelle' => \App\Http\Controllers\TransportsHistoriquesController::familles()[$l->famille] ?? $l->famille,
            'valeur' => (int) round($l->quantite), 'lien' => $filtre(['famille' => $l->famille]),
            'note' => ($l->famille === 'm3' ? Format::nombre($l->quantite, 3).' m³ · ' : '').Format::nombre($l->actes).' ligne(s) de produit'])" />
    </x-carte></div>
    <div class="col-xl-4"><x-carte titre="Par région">
        <x-barres :lignes="$barres($parRegion, fn ($k) => $k ?: 'Non précisée', 'region')" />
    </x-carte>
    <x-carte titre="Taxes">
        <x-barres :lignes="$barres($parRegime, fn ($k) => TH::REGIMES[$k] ?? 'Non précisé', 'regime')" />
    </x-carte></div>
    <div class="col-xl-4"><x-carte titre="Principaux bénéficiaires">
        <x-barres :lignes="$principaux->map(fn ($l) => (object) ['libelle' => $l->cle, 'valeur' => (int) $l->n, 'lien' => $filtre(['recherche' => $l->cle]), 'note' => Format::nombre($l->produits).' produit(s)'])" />
    </x-carte></div>
</div>

<x-carte titre="Autorisations relevées" icone="fa-list">
    <x-table-drf :lignes="$actes" vide="Aucune autorisation : lancez la vérification du dossier.">
        <x-slot:entetes><th><x-tri cle="annee">Année</x-tri></th><th><x-tri cle="beneficiaire">Bénéficiaire</x-tri></th><th>Produits</th><th><x-tri cle="region">Lieu</x-tri></th><th>Origine</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($actes as $a)
            <tr data-href="{{ route('transports-historiques.show', $a) }}">
                <td>{{ $a->annee ?? '—' }}<div class="sous-texte">{{ $a->date_signature ? 'signé le '.Format::date($a->date_signature) : (TH::SOURCES_ANNEE[$a->annee_source] ?? '') }}</div></td>
                <td><a href="{{ route('transports-historiques.show', $a) }}">{{ $a->beneficiaire ?? 'Non lu' }}</a>@if ($a->numero)<div class="sous-texte">N° {{ $a->numero }} {{ $a->serie }}</div>@endif</td>
                <td>{{ \Illuminate\Support\Str::limit(collect($a->produits)->map(fn ($p) => Format::nombre($p['quantite']).' '.$p['libelle'])->implode(', '), 110) }}</td>
                <td>{{ $a->localite }}<div class="sous-texte">{{ collect([$a->prefecture, $a->region])->filter()->implode(', ') }}</div></td>
                <td>{{ $a->libelleCategorie() }}@if ($a->regime)<div class="sous-texte">{{ TH::REGIMES[$a->regime] }}</div>@endif</td>
                <td class="text-end"><x-actions>
                    <li><a class="dropdown-item" href="{{ route('transports-historiques.show', $a) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir la fiche</a></li>
                    <li><a class="dropdown-item" href="{{ route('transports-historiques.fichier', $a->fichier_id) }}"><i class="fas fa-download fa-fw me-2"></i>Télécharger le fichier</a></li>
                </x-actions></td>
            </tr>
        @endforeach
    </x-table-drf>
</x-carte>
