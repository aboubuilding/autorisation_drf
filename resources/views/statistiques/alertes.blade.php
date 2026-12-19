@extends('layouts.app')
@section('titre', 'Alertes de quota')
@section('icone', 'fa-bell')
@section('fil', 'Statistiques')
@section('actions')
    <a class="btn btn-outline-success" href="{{ route('statistiques.alertes', ['export' => 1]) }}"><i class="fas fa-file-excel"></i> Excel</a>
    @can('admin.gerer')<a class="btn btn-outline-secondary" href="{{ route('administration.parametres') }}">Régler le seuil</a>@endcan
@endsection
@section('contenu')
<x-carte>
    <x-table-drf :lignes="$lignes" vide="Aucune alerte.">
        <x-slot:entetes><th>Importation</th><th>Opérateur</th><th>Produit</th><th class="text-end">Autorisé</th><th class="text-end">Transporté</th><th class="text-end">Restant</th><th>Statut</th><th></th></x-slot:entetes>
        @foreach ($lignes as $l)
            <tr><td>{{ $l->reference }}</td><td>{{ $l->raison_sociale }}</td><td>{{ $l->libelle_court }}</td><td class="text-end">@nombre($l->quantite_autorisee)</td>
                <td class="text-end">@nombre($l->quantite_transportee)</td><td class="text-end">@nombre($l->restant)</td><td><x-badge-statut :statut="$l->statut" /></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('sources.show', $l->autorisation_importation_id) }}">Ouvrir</a></td></tr>
        @endforeach
    </x-table-drf>
</x-carte>
@endsection
