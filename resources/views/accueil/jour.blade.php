@extends('layouts.app')
@section('titre', 'Activité du jour')
@section('icone', 'fa-calendar-day')
@section('fil', 'Tableau de bord')
@section('actions')
    <a class="btn btn-outline-primary" href="{{ route('tableau-de-bord') }}"><i class="fas fa-gauge-high"></i> Vue d’ensemble</a>
    @can('create', \App\Models\Transport::class)<a class="btn btn-primary" href="{{ route('transports.create') }}"><i class="fas fa-plus"></i> Nouvelle autorisation</a>@endcan
@endsection
@php
    use App\Support\Format;
    $c = $chiffres;
    $nbTransports = $c['saisis'] + $c['drive'];
    $ajout = fn ($m, string $verbe = 'Ajoutée') => $m->created_at?->isSameDay($jour)
        ? $verbe.' à '.$m->created_at->format('H:i') : $verbe.' le '.Format::date($m->created_at);
@endphp
@section('contenu')
    {{-- Bandeau : jour affiché et navigation d'un jour à l'autre --}}
    <section class="accueil-hero jour-hero" aria-label="Jour affiché">
        <div class="accueil-hero-texte">
            <p class="accueil-hero-date">{{ $aujourdhui ? 'Aujourd’hui' : 'Jour passé' }}</p>
            <h2>{{ \Illuminate\Support\Str::ucfirst($jour->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</h2>
            <p class="accueil-hero-sous">Autorisations de coupe et de transport <strong>signées ou ajoutées ce jour</strong>@if ($aujourdhui) — mise à jour à {{ now()->format('H:i') }}@endif</p>
        </div>
        <div class="jour-navigation">
            <a class="btn btn-light" href="{{ route('jour', ['date' => $jour->copy()->subDay()->toDateString()]) }}" title="Jour précédent"><i class="fas fa-chevron-left"></i><span class="visually-hidden">Jour précédent</span></a>
            <form method="get" action="{{ route('jour') }}" class="jour-choix">
                <label class="visually-hidden" for="jour-date">Jour</label>
                <input type="date" id="jour-date" name="date" class="form-control" value="{{ $jour->toDateString() }}" max="{{ today()->toDateString() }}" required>
                <button class="btn btn-jaune" type="submit">Afficher</button>
            </form>
            @unless ($aujourdhui)
                <a class="btn btn-light" href="{{ route('jour', ['date' => $jour->copy()->addDay()->toDateString()]) }}" title="Jour suivant"><i class="fas fa-chevron-right"></i><span class="visually-hidden">Jour suivant</span></a>
                <a class="btn btn-jaune" href="{{ route('jour') }}">Aujourd’hui</a>
            @endunless
        </div>
    </section>

    {{-- Chiffres du jour --}}
    <div class="jour-chiffres">
        <a class="jour-chiffre jour-chiffre--coupe" href="#coupes-du-jour">
            <span class="jour-chiffre__icone"><i class="fas fa-tree"></i></span>
            <span><strong>@nombre($c['coupes'])</strong> autorisation{{ $c['coupes'] > 1 ? 's' : '' }} de coupe
                <small>@nombre($c['pieds']) pieds · {{ Format::nombre($c['volume'], 3) }} m³</small></span>
        </a>
        <a class="jour-chiffre jour-chiffre--transport" href="#transports-du-jour">
            <span class="jour-chiffre__icone"><i class="fas fa-truck"></i></span>
            <span><strong>@nombre($nbTransports)</strong> autorisation{{ $nbTransports > 1 ? 's' : '' }} de transport
                <small>@nombre($c['saisis']) saisie{{ $c['saisis'] > 1 ? 's' : '' }} · @nombre($c['drive']) lue{{ $c['drive'] > 1 ? 's' : '' }} dans le Drive</small></span>
        </a>
        <div @class(['jour-chiffre', 'jour-chiffre--alerte' => $c['attente'] > 0])>
            <span class="jour-chiffre__icone"><i class="fas fa-hourglass-half"></i></span>
            <span><strong>@nombre($c['attente'])</strong> en attente de décision<small>parmi les actes du jour</small></span>
        </div>
        <div class="jour-chiffre">
            <span class="jour-chiffre__icone"><i class="fas fa-pen"></i></span>
            <span><strong>@nombre($c['brouillons'])</strong> brouillon{{ $c['brouillons'] > 1 ? 's' : '' }}<small>pas encore établi{{ $c['brouillons'] > 1 ? 's' : '' }}</small></span>
        </div>
    </div>

    {{-- Autorisations de coupe du jour --}}
    <section class="card jour-bloc jour-bloc--coupe" id="coupes-du-jour" aria-labelledby="titre-coupes-jour">
        <div class="card-header">
            <h3 id="titre-coupes-jour"><i class="fas fa-tree"></i> Autorisations de coupe du jour <span class="badge rounded-pill">{{ Format::nombre($c['coupes']) }}</span></h3>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('coupes.index') }}">Tous les actes de coupe</a>
        </div>
        <div class="card-body">
            @if ($c['coupes'] > $coupes->count())<p class="form-text">Les {{ $coupes->count() }} derniers ajoutés sont affichés.</p>@endif
            <x-table-drf :lignes="$coupes" :actions="false" :data-sans-datatable="$coupes->isEmpty()" vide="Aucune autorisation de coupe signée ou ajoutée ce jour.">
                <x-slot:entetes><th>Numéro</th><th>Signature</th><th>Bénéficiaire</th><th>Pieds · volume</th><th>Statut</th></x-slot:entetes>
                @foreach ($coupes as $a)
                    <tr data-href="{{ route('coupes.show', $a) }}">
                        <td><a href="{{ route('coupes.show', $a) }}">{{ $a->libelleNumero() }}</a><div class="sous-texte">{{ $a->type->libelle }}</div></td>
                        <td>{{ $a->date_signature ? Format::date($a->date_signature) : '—' }}<div class="sous-texte">{{ $ajout($a) }}</div></td>
                        <td>{{ $a->beneficiaire?->raison_sociale }}<div class="sous-texte">{{ $a->prefecture }}</div></td>
                        <td>@nombre($a->nb_pieds) pieds · {{ Format::nombre($a->volume_m3, 3) }} m³<div class="sous-texte">{{ $a->essences->pluck('essence.nom_commun')->implode(', ') }}</div></td>
                        <td><x-badge-statut :statut="$a->statut" /> <x-badge-decision :dossier="$a" /><div class="sous-texte">{{ $a->source->libelle() }}</div></td>
                    </tr>
                @endforeach
            </x-table-drf>
        </div>
    </section>

    {{-- Autorisations de transport du jour : saisies dans l'application et lues dans le Drive --}}
    <section class="card jour-bloc jour-bloc--transport" id="transports-du-jour" aria-labelledby="titre-transports-jour">
        <div class="card-header">
            <h3 id="titre-transports-jour"><i class="fas fa-truck"></i> Autorisations de transport du jour <span class="badge rounded-pill">{{ Format::nombre($nbTransports) }}</span></h3>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('transports.index') }}">Toutes les autorisations de transport</a>
        </div>
        <div class="card-body">
            @if ($nbTransports > $transports->count())<p class="form-text">Les {{ $transports->count() }} derniers ajoutés sont affichés.</p>@endif
            <x-table-drf :lignes="$transports" :actions="false" :data-sans-datatable="$transports->isEmpty()" vide="Aucune autorisation de transport signée ou ajoutée ce jour.">
                <x-slot:entetes><th>Numéro</th><th>Signature</th><th>Opérateur</th><th>Liée à</th><th>Produits</th><th>Statut</th></x-slot:entetes>
                @foreach ($transports as $t)
                    @if ($t instanceof \App\Models\TransportHistorique)
                        <tr data-href="{{ route('transports-historiques.show', $t) }}">
                            <td><a href="{{ route('transports-historiques.show', $t) }}">{{ $t->numero ?: 'Sans numéro' }}</a><div class="sous-texte">{{ $t->type?->libelle ?? 'Autorisation de transport' }}</div></td>
                            <td>{{ $t->date_signature ? Format::date($t->date_signature) : ($t->annee ?? '—') }}<div class="sous-texte">{{ $ajout($t, 'Lue dans le Drive') }}</div></td>
                            <td>{{ \Illuminate\Support\Str::limit($t->beneficiaire, 60) }}<div class="sous-texte">{{ $t->localite }}</div></td>
                            <td>@include('transports._liee')</td>
                            <td>{{ collect($t->produits ?? [])->filter(fn ($p) => ($p['quantite'] ?? 0) > 0)->map(fn ($p) => Format::nombre($p['quantite']).' '.($p['libelle'] ?? $p['famille'] ?? ''))->take(4)->implode(', ') }}</td>
                            <td>@if ($t->valide)<span class="badge text-bg-success">Valide</span>@else<span class="badge text-bg-danger">Invalidé</span>@endif<div class="sous-texte"><i class="fas fa-folder-open"></i> Lu dans le Drive</div></td>
                        </tr>
                    @else
                        <tr data-href="{{ route('transports.show', $t) }}">
                            <td><a href="{{ route('transports.show', $t) }}">{{ $t->libelleNumero() }}</a><div class="sous-texte">{{ $t->type->libelle }}</div></td>
                            <td>{{ $t->date_signature ? Format::date($t->date_signature) : '—' }}<div class="sous-texte">{{ $ajout($t) }}</div></td>
                            <td>{{ $t->operateur?->raison_sociale }}</td>
                            <td>@include('transports._liee')</td>
                            <td>{{ $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', ') }}</td>
                            <td><x-badge-statut :statut="$t->statut" /> <x-badge-decision :dossier="$t" /><div class="sous-texte">{{ $t->source->libelle() }}</div></td>
                        </tr>
                    @endif
                @endforeach
            </x-table-drf>
        </div>
    </section>
@endsection
@if ($aujourdhui)
    @push('scripts')
        {{-- Écran du jour laissé ouvert : rechargé toutes les cinq minutes --}}
        <script>setTimeout(() => window.location.reload(), 5 * 60 * 1000);</script>
    @endpush
@endif
