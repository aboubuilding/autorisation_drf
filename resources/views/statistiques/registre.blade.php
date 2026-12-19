@extends('layouts.app')
@section('titre', 'Registre et exports')
@section('icone', 'fa-book-open')
@section('fil', 'Statistiques')
@section('actions')
    @if ($type)
        <a class="btn btn-outline-success" href="{{ route('statistiques.registre', ['type' => $type->id, 'annee' => $annee, 'format' => 'xlsx']) }}">Excel</a>
        <a class="btn btn-outline-success" href="{{ route('statistiques.registre', ['type' => $type->id, 'annee' => $annee, 'format' => 'csv']) }}">CSV</a>
        <a class="btn btn-outline-secondary" href="{{ route('statistiques.json', ['type' => $type->id, 'annee' => $annee]) }}">JSON consolidés</a>
        <a class="btn btn-primary" href="{{ route('statistiques.registre', ['type' => $type->id, 'annee' => $annee, 'format' => 'pdf']) }}" target="_blank"><i class="fas fa-print"></i> Imprimer</a>
    @endif
@endsection
@section('contenu')
<form class="drf-filtres row g-2 mb-3" method="GET" data-filtres-auto>
    <div class="col-md-4"><label class="form-label" for="type">Type</label><select class="form-select" name="type" id="type">@foreach ($types as $t)<option value="{{ $t->id }}" @selected($type?->id === $t->id)>{{ $t->libelle }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label" for="annee">Année</label><input class="form-control" type="number" name="annee" id="annee" value="{{ $annee }}"></div>
    <div class="col-auto d-flex align-items-end"><button class="btn btn-primary">Afficher</button></div>
</form>
<x-carte>
    <x-table-drf :actions="false" :lignes="$lignes" vide="Registre vide pour cette année.">
        <x-slot:entetes>@foreach ($entetes as $e)<th>{{ $e }}</th>@endforeach</x-slot:entetes>
        @foreach ($lignes as $l)<tr>@foreach ($l as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach
    </x-table-drf>
</x-carte>
<x-carte titre="Exports récents">
    <ul class="list-unstyled mb-0">@forelse ($recents as $e)<li>{{ $e->created_at->format('d/m/Y H:i') }} — {{ $e->apres['titre'] ?? '' }} ({{ $e->apres['format'] ?? '' }}) — {{ $e->user?->name }}</li>@empty<li class="drf-vide">Aucun export.</li>@endforelse</ul>
</x-carte>
@endsection
