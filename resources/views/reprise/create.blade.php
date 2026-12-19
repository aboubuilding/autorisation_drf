@extends('layouts.app')
@section('titre', 'Nouveau lot')
@section('icone', 'fa-clock-rotate-left')
@section('fil', 'Reprise de l’historique')
@section('contenu')
<x-carte titre="Dossier source">
    <form method="GET" class="row g-2">
        <div class="col-md-6"><label class="form-label" for="dossier">Dossier de l’arborescence Drive</label>
            <select class="form-select" name="dossier" id="dossier"><option value="">— Choisir —</option>@foreach ($dossiers as $d)<option @selected($dossier === $d)>{{ $d }}</option>@endforeach</select></div>
        <div class="col-auto d-flex align-items-end"><button class="btn btn-outline-primary">Compter les fichiers</button></div>
    </form>
    @if (! $dossiers)<p class="form-text">Placez les anciens documents dans un sous-dossier du dossier d’archive (par exemple « ANCIENS »).</p>@endif
    @if ($comptes)<p class="mt-3">@foreach ($comptes as $ext => $n)<span class="badge text-bg-secondary me-2">{{ $ext }} : {{ $n }}</span>@endforeach</p>@endif
</x-carte>
@if ($comptes)
<x-carte titre="Options">
    <form method="POST" action="{{ route('reprise.store') }}" data-ajax class="row" novalidate>
        @csrf <input type="hidden" name="dossier" value="{{ $dossier }}">
        <x-champ nom="du" label="Période du" type="date" /><x-champ nom="au" label="au" type="date" />
        <x-champ nom="type_probable" label="Type probable" type="select" :options="$types" />
        <x-champ nom="echantillon" label="Taille de l’échantillon pilote" type="number" valeur="50" />
        <x-champ nom="action" label="Action" type="select" :options="['inventaire' => 'Lancer l’inventaire', 'pilote' => 'Lancer le pilote sur un échantillon', 'complet' => 'Lancer l’analyse complète en tâche de fond']" :vide="false" />
        <div class="col-12 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" checked disabled id="copie"><label class="form-check-label" for="copie">Copier sans déplacer (les originaux ne sont jamais modifiés)</label></div></div>
        <div class="col-12 mb-3"><div class="form-check"><input class="form-check-input" type="checkbox" name="sauvegarde" value="1" id="sauvegarde"><label class="form-check-label" for="sauvegarde">Je confirme qu’une sauvegarde du Drive existe</label></div></div>
        <div class="col-12"><button class="btn btn-primary" type="submit">Lancer</button></div>
    </form>
</x-carte>
@endif
@endsection
