@extends('layouts.app')
@section('titre', 'Paramètres')
@section('icone', 'fa-sliders')
@section('fil', 'Administration')
@section('actions')
    <button class="btn btn-outline-secondary" data-action-url="{{ route('administration.parametres.tester', ['test' => 'connexion']) }}">Tester la connexion Drive</button>
    <button class="btn btn-outline-secondary" data-action-url="{{ route('administration.parametres.tester', ['test' => 'ecriture']) }}">Tester l’écriture</button>
@endsection
@section('contenu')
<form method="POST" action="{{ route('administration.parametres.enregistrer') }}" data-ajax novalidate>
    @csrf
    @foreach ($groupes as $groupe => $champs)
        <x-carte :titre="$groupe"><div class="row">
            @foreach ($champs as $cle => $def)
                <x-champ :nom="$cle" :label="$def[0]" :type="$def[1]" :options="$def[3] ?? null" :valeur="$valeurs[$cle]" :vide="false" />
            @endforeach
        </div></x-carte>
    @endforeach
    <p class="form-text">Numérotation (suffixe, longueur, remise à zéro, validité) : réglée par type dans <a href="{{ route('referentiels.index', 'types') }}">Types d’autorisation</a>.</p>
    <button class="btn btn-primary" type="submit">Enregistrer</button>
</form>
@endsection
