@extends('layouts.app')
@section('titre', 'Suivi des lots')
@section('icone', 'fa-layer-group')
@section('fil', 'Reprise de l’historique')
@section('actions')<a class="btn btn-primary" href="{{ route('reprise.create') }}">Nouveau lot</a>@endsection
@section('contenu')<x-carte><div id="liste" data-liste data-intervalle="15">@include($fragment)</div></x-carte>@endsection
