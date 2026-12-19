@extends('layouts.app')
@section('titre', 'Mon compte')
@section('icone', 'fa-user-gear')
@section('contenu')
<div class="row">
    <div class="col-lg-5">
        <x-carte titre="Mes informations" icone="fa-id-card">
            <dl class="drf-fiche">
                <dt>Nom</dt><dd>{{ auth()->user()->name }}</dd>
                <dt>E-mail</dt><dd>{{ auth()->user()->email }}</dd>
                <dt>Profil</dt><dd>{{ auth()->user()->roleLibelle() }}</dd>
                <dt>Types attribués</dt><dd>{{ auth()->user()->idsTypesAutorises() === null ? 'Tous les types' : (auth()->user()->types->pluck('libelle')->implode(', ') ?: 'Aucun') }}</dd>
            </dl>
        </x-carte>
    </div>
    <div class="col-lg-7">
        <x-carte titre="Changer de mot de passe" icone="fa-key">
            <form method="POST" action="{{ route('compte.mot-de-passe') }}" data-ajax data-reinitialiser novalidate>
                @csrf @method('PUT')
                <div class="row">
                    <x-champ nom="actuel" label="Mot de passe actuel" type="password" requis col="col-12" />
                    <x-champ nom="password" label="Nouveau mot de passe" type="password" requis />
                    <x-champ nom="password_confirmation" label="Confirmation" type="password" requis />
                </div>
                <button class="btn btn-primary" type="submit">Modifier</button>
            </form>
        </x-carte>
    </div>
</div>
@endsection
