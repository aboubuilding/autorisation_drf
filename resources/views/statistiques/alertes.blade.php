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
        <x-slot:entetes><th>Importation</th><th>Produit</th><th class="text-end">Autorisé · Transporté</th><th class="text-end">Restant</th><th>Statut</th><th class="text-end">Actions</th></x-slot:entetes>
        @foreach ($lignes as $l)
            <tr><td>{{ $l->reference }}<div class="sous-texte">{{ $l->raison_sociale }}</div></td><td>{{ $l->libelle_court }}</td><td class="text-end">@nombre($l->quantite_autorisee) · @nombre($l->quantite_transportee)</td>
                <td class="text-end">@nombre($l->restant)</td><td><x-badge-statut :statut="$l->statut" /></td>
                <td class="text-end">
                <x-actions>
                    <li><a class="dropdown-item" href="{{ route('sources.show', $l->autorisation_importation_id) }}"><i class="fas fa-eye fa-fw me-2"></i>Ouvrir</a></li>
                </x-actions>
            </td></tr>
        @endforeach
    </x-table-drf>
</x-carte>
@endsection
