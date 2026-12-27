@php
    use App\Support\Format;
    $liste = fn (array $l, array $plus = []) => route($l['famille'] === 'transport' ? 'transports.index' : 'coupes.index', ['type' => $l['type']->id] + $plus);
    $familles = [
        'coupe' => ['titre' => 'Autorisations de coupe', 'court' => 'Coupe et dégagement', 'icone' => 'fa-tree', 'index' => 'coupes.index', 'show' => 'coupes.show', 'creer' => \App\Models\AutorisationCoupe::class, 'nouveau' => 'coupes.create'],
        'transport' => ['titre' => 'Autorisations de transport', 'court' => 'Transport', 'icone' => 'fa-truck', 'index' => 'transports.index', 'show' => 'transports.show', 'creer' => \App\Models\Transport::class, 'nouveau' => 'transports.create'],
    ];
    // Familles affichées : au moins un type ou un acte récent
    $affichees = collect($familles)->filter(fn ($fam, $f) => $parType->where('famille', $f)->isNotEmpty() || $recentes[$f]->isNotEmpty());
    // Un type est « actif » sur la période s'il a au moins un acte, quel que soit son état
    $actif = fn (array $l) => $l['valides'] || $l['attente'] || $l['brouillons'] || $l['non_valides'] || $l['annules'];
    $u = auth()->user();
@endphp

{{-- Synthèse : une carte par famille --}}
<div class="row g-3 mb-3">
    @foreach ($affichees as $f => $fam)
        @php
            $types = $parType->where('famille', $f)->values();
            $somme = fn (string $cle) => $types->sum($cle);
            $aTraiter = [
                ['En attente de décision', $somme('attente'), route($fam['index'], ['decision' => 'attente']), 'fa-hourglass-half'],
                ['Brouillons', $somme('brouillons'), route($fam['index'], ['statut' => 'brouillon']), 'fa-pen'],
                ['Invalidées', $somme('non_valides'), route($fam['index'], ['decision' => 'non']), 'fa-circle-xmark'],
                ['Annulées', $somme('annules'), route('annulations.index', ['famille' => $f]), 'fa-ban'],
            ];
        @endphp
        <div class="col-xl-6">
            <article class="synthese synthese-{{ $f }} h-100" aria-labelledby="synthese-{{ $f }}">
                <header class="synthese-entete">
                    <span class="synthese-icone" aria-hidden="true"><i class="fas {{ $fam['icone'] }}"></i></span>
                    <h3 id="synthese-{{ $f }}">{{ $fam['titre'] }}</h3>
                    <div class="synthese-actions">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route($fam['index']) }}">Tous les actes</a>
                        @can('create', $fam['creer'])<a class="btn btn-sm btn-primary" href="{{ route($fam['nouveau']) }}"><i class="fas fa-plus"></i> Nouveau</a>@endcan
                    </div>
                </header>
                <div class="synthese-corps">
                    <a class="synthese-chiffre" href="{{ route($fam['index'], ['decision' => 'oui']) }}">
                        <strong>{{ Format::nombre($somme('valides')) }}</strong>
                        <span>{{ $f === 'transport' ? 'autorisations valides' : 'autorisations validées' }}</span>
                        <small>{{ $f === 'transport' ? 'saisies et lues dans le Drive, sur la période' : 'sur la période' }}</small>
                    </a>
                    <dl class="synthese-cles">
                        @if ($f === 'coupe')
                            <div><dt><i class="fas fa-tree"></i> Pieds</dt><dd>{{ Format::nombre($somme('pieds')) }}</dd></div>
                            <div><dt><i class="fas fa-cube"></i> Volume (m³)</dt><dd>{{ Format::nombre($somme('volume'), 3) }}</dd></div>
                            <div><dt><i class="fas fa-vector-square"></i> Superficie (ha)</dt><dd>{{ Format::nombre($somme('superficie'), 2) }}</dd></div>
                        @else
                            <div><dt><i class="fas fa-boxes-stacked"></i> Quantité autorisée</dt><dd>{{ Format::nombre($somme('quantite')) }}</dd></div>
                            <div><dt><i class="fas fa-folder-open"></i> Dont lus dans le Drive</dt><dd><a href="{{ route('transports.index', ['origine' => 'drive']) }}">{{ Format::nombre($drive) }}</a></dd></div>
                            <div><dt><i class="fas fa-gauge"></i> Importations proches de l’épuisement</dt><dd><a href="{{ route('quotas.index', ['alerte' => 1]) }}">{{ Format::nombre($alertes->count()) }}</a></dd></div>
                        @endif
                    </dl>
                </div>
                <footer class="synthese-traiter" aria-label="À traiter">
                    @foreach ($aTraiter as [$libelle, $n, $lien, $icone])
                        <a @class(['pastille', 'pastille-forte' => $n && $loop->index < 2]) href="{{ $lien }}"><i class="fas {{ $icone }}"></i> {{ $libelle }} <b>{{ Format::nombre($n) }}</b></a>
                    @endforeach
                </footer>
            </article>
        </div>
    @endforeach
</div>

{{-- À surveiller --}}
<div class="veille mb-4" aria-label="À surveiller">
    <span class="veille-titre"><i class="fas fa-binoculars"></i> À surveiller</span>
    @php
        $veille = [
            ['Boîte de dépôt', $depot, 'documents en attente', 'fa-inbox', $u->can('depot.traiter') ? route('depot.index') : null],
            ['Archivage en attente', $file_archivage, 'dernier dépôt : '.Format::dateHeure($dernier_depot), 'fa-cloud-arrow-up', null],
            ['Anomalies non résolues', $anomalies, 'rapprochement base et Drive', 'fa-triangle-exclamation', $u->can('rapprochement.consulter') ? route('rapprochement.index') : null],
        ];
    @endphp
    @foreach ($veille as [$libelle, $n, $detail, $icone, $lien])
        @php $contenu = '<i class="fas '.e($icone).'"></i><span><b>'.e(Format::nombre($n)).'</b> '.e($libelle).'<small>'.e($detail).'</small></span>'; @endphp
        @if ($lien)<a href="{{ $lien }}" @class(['veille-item', 'veille-alerte' => $n > 0])>{!! $contenu !!}</a>
        @else<div @class(['veille-item', 'veille-alerte' => $n > 0])>{!! $contenu !!}</div>@endif
    @endforeach
    <a class="veille-item veille-lien" href="{{ route('actes-drive.index') }}"><i class="fas fa-folder-open"></i><span>Voir tous les actes du Drive</span></a>
</div>

{{-- Détail par famille --}}
@foreach ($affichees as $f => $fam)
    @php
        $types = $parType->where('famille', $f)->values();
        [$actifs, $vides] = $types->partition($actif);
        $total = max(1, $types->sum('valides'));
    @endphp
    <section class="famille-bloc famille-{{ $f }}" aria-labelledby="titre-{{ $f }}">
        <h3 class="famille-detail-titre" id="titre-{{ $f }}"><i class="fas {{ $fam['icone'] }}"></i> {{ $fam['titre'] }} <span>par type</span></h3>

        <div class="row g-3 mb-2">
            @foreach ($actifs as $l)
                @php $part = round(100 * $l['valides'] / $total); $partTexte = $l['valides'] && ! $part ? '< 1 %' : $part.' %'; @endphp
                <div class="col-md-6 col-xl-4">
                    <article class="type-carte type-{{ $f }} h-100">
                        <header><h4><a href="{{ $liste($l) }}">{{ $l['type']->libelle }}</a></h4></header>
                        <div class="type-total"><strong>{{ Format::nombre($l['valides']) }}</strong> <span>{{ $f === 'transport' ? 'valide'.($l['valides'] > 1 ? 's' : '') : 'validée'.($l['valides'] > 1 ? 's' : '') }}</span></div>
                        <div class="type-part" title="{{ $partTexte }} des actes {{ $f === 'transport' ? 'valides' : 'validés' }} de la famille">
                            <div class="type-part-barre"><span style="width: {{ $part }}%" @class(['minimum' => $l['valides'] > 0])></span></div><small>{{ $partTexte }}</small>
                        </div>
                        <dl class="type-cles">
                            @if ($f === 'transport')
                                <div><dt>Quantité autorisée</dt><dd>{{ Format::nombre($l['quantite']) }}</dd></div>
                                <div><dt>Opérateurs</dt><dd>{{ Format::nombre($l['tiers']) }}</dd></div>
                                <div><dt>Lus dans le Drive</dt><dd>{{ Format::nombre($l['drive']) }}</dd></div>
                            @else
                                <div><dt>Pieds</dt><dd>{{ Format::nombre($l['pieds']) }}</dd></div>
                                <div><dt>Volume (m³)</dt><dd>{{ Format::nombre($l['volume'], 3) }}</dd></div>
                                <div><dt>Superficie (ha)</dt><dd>{{ Format::nombre($l['superficie'], 2) }}</dd></div>
                                <div><dt>Bénéficiaires</dt><dd>{{ Format::nombre($l['tiers']) }}</dd></div>
                            @endif
                        </dl>
                        @if ($l['produits']->isNotEmpty())
                            <p class="sous-texte mb-0">{{ $l['produits']->map(fn ($p) => Format::nombre($p->quantite).' '.$p->libelle)->implode(' · ') }}</p>
                        @endif
                        <footer>
                            <span @class(['fort' => $l['attente']])>En attente : {{ $l['attente'] }}</span>
                            <span @class(['fort' => $l['brouillons']])>Brouillons : {{ $l['brouillons'] }}</span>
                            <span>Invalidées : {{ $l['non_valides'] }}</span>
                            <span>Annulées : {{ $l['annules'] }}</span>
                            <span>Dernier acte : {{ $l['dernier'] ? Format::date($l['dernier']) : '—' }}</span>
                        </footer>
                    </article>
                </div>
            @endforeach
            @if ($types->isEmpty())<div class="col-12"><p class="drf-vide">Aucun type d’autorisation.</p></div>@endif
        </div>
        @if ($vides->isNotEmpty())
            {{-- Types sans aucun acte sur la période : regroupés sur une ligne plutôt qu'en cartes vides --}}
            <p class="types-vides"><i class="fas fa-circle-info"></i> Aucun acte sur la période :
                @foreach ($vides as $l)<a href="{{ $liste($l) }}">{{ $l['type']->libelle }}</a>@if ($l['dernier'])<span class="sous-texte"> (dernier acte : {{ Format::date($l['dernier']) }})</span>@endif{{ $loop->last ? '.' : ',' }} @endforeach
            </p>
        @endif

        <div class="row g-3">
            <div class="col-xl-8">
                <x-carte titre="Derniers actes ajoutés" icone="fa-list">
                    <x-table-drf :lignes="$recentes[$f]" :actions="false">
                        <x-slot:entetes><th>Numéro</th><th>Type</th><th>{{ $f === 'transport' ? 'Opérateur' : 'Bénéficiaire' }}</th><th>Statut</th></x-slot:entetes>
                        @foreach ($recentes[$f] as $d)
                            @if ($d instanceof \App\Models\TransportHistorique)
                                <tr data-href="{{ route('transports-historiques.show', $d) }}">
                                    <td><a href="{{ route('transports-historiques.show', $d) }}">{{ $d->numero ?: 'Sans numéro' }}</a></td>
                                    <td>{{ $d->type?->libelle }}</td><td>{{ \Illuminate\Support\Str::limit($d->beneficiaire, 50) }}</td>
                                    <td><span class="badge text-bg-success">Valide</span> <span class="sous-texte"><i class="fas fa-folder-open"></i> Drive</span></td></tr>
                                @continue
                            @endif
                            <tr data-href="{{ route($fam['show'], $d) }}">
                                <td><a href="{{ route($fam['show'], $d) }}">{{ $d->libelle_numero }}</a></td>
                                <td>{{ $d->type->libelle }}</td><td>{{ $d->beneficiairePrincipal()?->raison_sociale }}</td><td><x-badge-statut :statut="$d->statut" /> <x-badge-decision :dossier="$d" /></td></tr>
                        @endforeach
                    </x-table-drf>
                </x-carte>
            </div>
            <div class="col-xl-4">
                <x-carte titre="Expirent sous deux jours" icone="fa-clock">
                    @forelse ($expirent[$f] as $d)<div><a href="{{ route($fam['show'], $d) }}">{{ $d->libelle_numero }}</a> — @date($d->date_expiration)</div>@empty<p class="drf-vide">Aucun.</p>@endforelse
                </x-carte>
                @if ($f === 'transport')
                    <x-carte titre="Importations proches de l’épuisement" icone="fa-gauge">
                        @forelse ($alertes as $id => $l)<div class="mb-1"><a href="{{ route('sources.show', $id) }}">{{ $l->first()->reference }}</a> — {{ $l->map(fn ($x) => $x->restant.' '.$x->libelle_court)->implode(', ') }}</div>@empty<p class="drf-vide">Aucune.</p>@endforelse
                    </x-carte>
                @endif
            </div>
        </div>
    </section>
@endforeach
