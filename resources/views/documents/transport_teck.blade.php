@extends('documents.transport')

@section('libelle_restant', 'Quantité restante à acquitter')
@section('libelle_provenance', 'Localisation des produits')

@section('obligations')
    <p>{{ $b['operateur'] }} est tenu de s’acquitter des taxes de péage en vigueur le long de l’itinéraire.</p>
    <p>Chaque départ est visé par {{ $b['directeur_suivi'] ?: 'le directeur préfectoral chargé des ressources forestières' }}
        et par {{ $b['secteur_odef'] ?: 'le chef de secteur de l’ODEF de la zone' }}.</p>
    <p>{{ $b['operateur'] }} informera la direction préfectorale du lieu de destination de l’arrivée des produits.</p>
@endsection

@section('nb')
    <li>La photocopie de la présente autorisation est interdite.</li>
    <li>La présente autorisation est valable pour {{ $b['validite_lettres'] }} ({{ $b['validite_jours'] }}) jours à compter de la date de signature.</li>
    <li>La présente autorisation n’est pas cessible.</li>
@endsection
