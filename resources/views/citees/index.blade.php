@extends('layouts.app')
@php $coupe = $nature === 'coupe'; @endphp
@section('titre', $coupe ? 'Quotas des coupes citées par les transports' : 'Importations reconstituées depuis le Drive')
@section('icone', $coupe ? 'fa-tree' : 'fa-file-import')
@section('fil', $coupe ? 'Autorisations de coupe' : 'Importations et quotas')
@section('contenu')
    <p class="text-muted">
        @if ($coupe)
            Autorisations de coupe citées par les autorisations de transport du Drive. Plusieurs transports peuvent être liés à une même coupe : leur quota est suivi ici.
            Quand l’acte de coupe est dans l’application, il s’ouvre depuis la fiche ; sinon l’autorisation est seulement mentionnée.
        @else
            Le Drive ne contient pas les autorisations d’importation : elles sont reconstituées à partir des autorisations de transport qui les citent (numéro, date, opérateur, quantités, quittances).
        @endif
    </p>
    <x-filtres :export="route('citees.export', request()->query() + ['nature' => $nature])">
        <input type="hidden" name="nature" value="{{ $nature }}">
        @if ($coupe)<input type="hidden" name="famille" value="coupe">@endif
        <x-filtre nom="q" label="Numéro ou bénéficiaire" />
        <x-filtre nom="annee" label="Année" :options="$annees" />
        <x-filtre nom="quota" label="Quota" :options="\App\Models\AutorisationCitee::QUOTAS" />
        <x-filtre nom="type" label="Type de transport" :options="$types" />
        @if ($coupe)<x-filtre nom="rattachee" label="Acte de coupe" :options="['1' => 'Dans l’application', '0' => 'Seulement cité']" />@endif
    </x-filtres>
    <x-carte><div id="liste" data-liste>@include($fragment)</div></x-carte>
@endsection
