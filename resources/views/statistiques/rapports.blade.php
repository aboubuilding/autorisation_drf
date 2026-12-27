@extends('layouts.app')
@section('titre', 'Rapports détaillés')
@section('icone', 'fa-table')
@section('fil', 'Statistiques')
@section('actions')
    <a class="btn btn-outline-success" href="{{ route('statistiques.rapports.export', ['xlsx'] + request()->query()) }}"><i class="fas fa-file-excel"></i> Excel</a>
    <a class="btn btn-outline-danger" href="{{ route('statistiques.rapports.export', ['pdf'] + request()->query()) }}"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('contenu')
<form class="drf-filtres row g-2 mb-3" method="GET">
    <div class="col-md-3"><label class="form-label" for="rapport">Rapport</label><select class="form-select" name="rapport" id="rapport" required>
        @foreach (\App\Services\StatistiqueService::RAPPORTS as $k => $v)<option value="{{ $k }}" @selected($code === $k)>{{ $v }}</option>@endforeach
    </select></div>
    <x-filtre nom="du" label="Du" type="date" /><x-filtre nom="au" label="Au" type="date" />
    <x-filtre nom="type" label="Type" :options="$types" />
    @if ($code === 'par_prefecture')<x-filtre nom="region" label="Région" :options="\App\Models\Prefecture::whereNotNull('region')->distinct()->orderBy('region')->pluck('region', 'region')->all()" />@endif
    <div class="col-auto d-flex align-items-end"><button class="btn btn-primary">Afficher</button></div>
</form>
<div class="row">
    @php $large = count($entetes) > 6; @endphp
    <div class="{{ $large ? 'col-12' : 'col-lg-9' }}"><x-carte :titre="\App\Services\StatistiqueService::RAPPORTS[$code]">
        <x-table-drf :actions="false" :lignes="$lignes">
            <x-slot:entetes>@foreach ($entetes as $e)<th>{{ $e }}</th>@endforeach</x-slot:entetes>
            @foreach ($lignes as $l)<tr>@foreach ($l as $v)<td class="{{ is_int($v) ? 'text-end' : '' }}">{{ $v }}</td>@endforeach</tr>@endforeach
        </x-table-drf>
    </x-carte></div>
    <div class="{{ $large ? 'col-lg-4' : 'col-lg-3' }}"><x-carte titre="Jeux de filtres">
        @forelse ($jeux as $nom => $q)<div><a href="{{ route('statistiques.rapports', $q) }}">{{ $nom }}</a></div>@empty<p class="drf-vide">Aucun jeu enregistré.</p>@endforelse
        <form method="POST" action="{{ route('statistiques.filtres') }}" data-ajax data-recharger-page class="mt-2">
            @csrf <input type="hidden" name="requete" value="{{ http_build_query(request()->query() + ['rapport' => $code]) }}">
            <x-champ nom="nom" label="Enregistrer ces filtres sous" requis col="col-12" />
            <button class="btn btn-outline-primary btn-sm" type="submit">Enregistrer</button>
        </form>
    </x-carte></div>
</div>
@endsection
