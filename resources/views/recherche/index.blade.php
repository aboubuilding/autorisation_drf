@extends('layouts.app')
@php use App\Support\Format; @endphp
@section('titre', 'Recherche')
@section('icone', 'fa-magnifying-glass')
@section('contenu')
    <x-carte>
        <form method="GET" action="{{ route('recherche') }}" class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label" for="r_q">Numéro, bénéficiaire, société ou lieu</label><input class="form-control" id="r_q" name="q" value="{{ $f['q'] ?? '' }}" maxlength="120"></div>
            <div class="col-6 col-md-2"><label class="form-label" for="r_famille">Famille</label>
                <select class="form-select" id="r_famille" name="famille"><option value="">Toutes</option>
                    @foreach (['coupe' => 'Coupes', 'transport' => 'Transports', 'historique' => 'Transports lus dans le Drive'] as $k => $v)<option value="{{ $k }}" @selected(($f['famille'] ?? '') === $k)>{{ $v }}</option>@endforeach
                </select></div>
            <div class="col-6 col-md-2"><label class="form-label" for="r_type">Type</label>
                <select class="form-select" id="r_type" name="type"><option value="">Tous</option>
                    @foreach ($types as $id => $libelle)<option value="{{ $id }}" @selected((string) ($f['type'] ?? '') === (string) $id)>{{ $libelle }}</option>@endforeach
                </select></div>
            <div class="col-4 col-md-1"><label class="form-label" for="r_annee">Année</label><input class="form-control" type="number" id="r_annee" name="annee" value="{{ $f['annee'] ?? '' }}"></div>
            <div class="col-4 col-md-1"><label class="form-label" for="r_mois">Mois</label>
                <select class="form-select" id="r_mois" name="mois"><option value="">—</option>@for ($m = 1; $m <= 12; $m++)<option value="{{ $m }}" @selected((int) ($f['mois'] ?? 0) === $m)>{{ Format::mois($m) }}</option>@endfor</select></div>
            <div class="col-4 col-md-2"><label class="form-label" for="r_statut">Statut</label>
                <select class="form-select" id="r_statut" name="statut"><option value="">Tous</option>
                    @foreach (\App\Services\RechercheService::STATUTS as $k => $v)<option value="{{ $k }}" @selected(($f['statut'] ?? '') === $k)>{{ $v }}</option>@endforeach
                </select></div>
            <div class="col-md-3"><label class="form-label" for="r_pref">Préfecture</label><input class="form-control" id="r_pref" name="prefecture" value="{{ $f['prefecture'] ?? '' }}" maxlength="100"></div>
            <div class="col-md-2"><button class="btn btn-primary w-100"><i class="fas fa-magnifying-glass"></i> Rechercher</button></div>
        </form>
    </x-carte>

    @if (! $f)
        <p class="drf-vide">Saisissez un critère.</p>
    @else
        @php $titres = ['coupe' => 'Autorisations de coupe et de dégagement', 'transport' => 'Autorisations de transport', 'historique' => 'Autorisations de transport lues dans le Drive', 'operateur' => 'Opérateurs et bénéficiaires']; @endphp
        @foreach ($resultats as $cle => $r)
            <x-carte :titre="$titres[$cle].' — '.Format::nombre($r['total']).' résultat'.($r['total'] > 1 ? 's' : '')">
                @if ($r['lignes']->isEmpty())<p class="drf-vide mb-0">Aucun résultat.</p>@else
                <ul class="list-unstyled mb-0">
                    @foreach ($r['lignes'] as $l)
                        <li class="mb-1">
                            @if ($cle === 'coupe')<a href="{{ route('coupes.show', $l) }}">{{ $l->libelle_numero }}</a> — {{ $l->type->libelle }} — {{ $l->beneficiaire?->raison_sociale }} — @date($l->date_signature) {{ $l->prefecture ? '— '.$l->prefecture : '' }} <x-badge-decision :dossier="$l" />
                            @elseif ($cle === 'transport')<a href="{{ route('transports.show', $l) }}">{{ $l->libelle_numero }}</a> — {{ $l->type->libelle }} — {{ $l->operateur?->raison_sociale }} — @date($l->date_signature) <x-badge-decision :dossier="$l" />
                            @elseif ($cle === 'historique')<a href="{{ route('transports-historiques.show', $l) }}">{{ $l->beneficiaire ?: 'Transport n° '.$l->id }}</a> — {{ $l->libelleCategorie() }} — {{ $l->annee ?: 'sans année' }} {{ $l->localite ? '— '.$l->localite : '' }} @if (! $l->valide)<span class="badge text-bg-danger">Invalidé</span>@endif
                            @else<a href="{{ route('operateurs.fiche', $l) }}">{{ $l->raison_sociale }}</a>@endif
                        </li>
                    @endforeach
                </ul>
                @if ($r['total'] > \App\Services\RechercheService::LIMITE)<p class="sous-texte mt-2 mb-0">Seuls les {{ \App\Services\RechercheService::LIMITE }} premiers sont affichés : précisez la recherche.</p>@endif
                @endif
            </x-carte>
        @endforeach
    @endif
@endsection
