@extends('layouts.app')
@section('titre', $s ? 'Fiche '.$s->reference : 'Nouvelle importation')
@section('icone', 'fa-file-import')
@section('fil', 'Importations et quotas')
@section('actions')
    @if ($s)
        @can('brouillon.gerer')
            @if ($s->statut->value === 'ouverte')<a class="btn btn-primary" href="{{ route('transports.create', ['source' => $s->id]) }}"><i class="fas fa-truck"></i> Créer un transport</a>@endif
        @endcan
        <x-badge-statut :statut="$s->statut" class="align-self-center" />
    @endif
@endsection
@php
    $modifiable = $s ? auth()->user()->can('update', $s) && $s->statut->value !== 'annulee' : true;
    $lignes = $s ? $s->lignes->map(fn ($l) => ['produit_id' => $l->produit_id, 'quantite_autorisee' => $l->quantite_autorisee, 'quantite_anterieure' => $l->quantite_anterieure])->all() : [['produit_id' => '', 'quantite_autorisee' => '']];
@endphp
@section('contenu')
@if ($s)
    <x-carte titre="Situation du quota de l’importation" icone="fa-gauge">
        <x-slot:actions>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('quotas.index', ['q' => $s->reference]) }}"><i class="fas fa-gauge"></i> Suivi des quotas</a>
                <a class="btn btn-sm btn-outline-success" href="{{ route('quotas.releve', $s) }}"><i class="fas fa-file-excel"></i> Relevé Excel</a>
                <a class="btn btn-sm btn-outline-danger" href="{{ route('quotas.releve', [$s, 'format' => 'pdf']) }}"><i class="fas fa-file-pdf"></i> Relevé PDF</a>
            </div>
        </x-slot:actions>
        @unless ($s->type->suivi_quota)<p class="form-text">Le contrôle de dépassement n’est pas appliqué à ce type de transport : la situation est donnée à titre de suivi.</p>@endunless
        @include('quotas.jauges', ['situation' => $situation])
    </x-carte>
    <x-carte titre="Transports rattachés" icone="fa-truck">
        <x-table-drf :lignes="$s->transports" :actions="false" vide="Aucun transport.">
            <x-slot:entetes><th>Numéro</th><th>Date</th><th>Quittance</th><th class="text-end">Quantité</th><th>Statut</th></x-slot:entetes>
            @foreach ($s->transports as $t)
                <tr data-href="{{ route('transports.show', $t) }}"><td>{{ $t->libelleNumero() }}</td><td>@date($t->date_signature)</td><td>{{ $t->quittance?->numero ?? '—' }}</td>
                    <td class="text-end">@nombre($t->lignes->sum('quantite'))</td><td><x-badge-statut :statut="$t->statut" /></td></tr>
            @endforeach
        </x-table-drf>
    </x-carte>
@endif

<form method="POST" action="{{ $s ? route('sources.update', $s) : route('sources.store') }}" data-ajax enctype="multipart/form-data" novalidate id="fiche">
    @csrf @if ($s) @method('PUT') @endif
    <fieldset @disabled(! $modifiable)>
        <x-carte titre="Dossier source" icone="fa-file-signature">
            <div class="row">
                <x-champ nom="type_transport_id" label="Type de transport" type="select" :options="$types" :valeur="$s?->type_transport_id ?? (request()->integer('type') ?: null)" requis col="col-md-4" />
                <x-champ nom="nature_source" label="Nature" type="select" :options="\App\Enums\NatureSource::options()" :valeur="$s?->nature_source ?? 'importation'" requis col="col-md-4" />
                <x-champ nom="reference" label="Référence" :valeur="$s?->reference" requis col="col-md-4" />
                <x-champ nom="date_autorisation" label="Date" type="date" :valeur="$s?->date_autorisation" requis col="col-md-4" />
                <x-champ nom="operateur_id" label="Opérateur" type="select" :options="$operateurs" :valeur="$s?->operateur_id" requis col="col-md-6" id="operateur_id" />
                <div class="col-md-2 mb-3 d-flex align-items-end">
                    @can('operateurs.gerer')<button type="button" class="btn btn-outline-primary w-100" data-bs-toggle="modal" data-bs-target="#operateur-rapide" data-action="{{ route('operateurs.rapide', 'operateurs') }}"><i class="fas fa-user-plus"></i> Nouveau</button>@endcan
                </div>
                <x-champ nom="provenance_localite" label="Provenance : localité" :valeur="$s?->provenance_localite" col="col-md-3" />
                <x-champ nom="provenance_prefecture" label="Préfecture" :valeur="$s?->provenance_prefecture" col="col-md-3" />
                <x-champ nom="provenance_region" label="Région" :valeur="$s?->provenance_region" col="col-md-3" />
                <x-champ nom="provenance_pays" label="Pays" :valeur="$s?->provenance_pays" col="col-md-3" />
            </div>
        </x-carte>
        <x-carte titre="Lignes (produit, quantité autorisée)" icone="fa-list">
            <x-repeteur nom="lignes" :minimum="1" ajouter="Ajouter un produit">
                <x-slot:modele>@include('sources.ligne', ['i' => '__INDEX__', 'l' => []])</x-slot:modele>
                @foreach ($lignes as $i => $l)@include('sources.ligne', ['i' => $i, 'l' => $l])@endforeach
            </x-repeteur>
            @if ($s)
                <div class="row mt-3"><x-champ nom="motif" label="Motif (obligatoire si une quantité autorisée change)" col="col-md-8" /></div>
            @endif
        </x-carte>
        <x-carte titre="Observations et pièces jointes" icone="fa-paperclip">
            <div class="row">
                <x-champ nom="observations" label="Observations" type="textarea" :valeur="$s?->observations" col="col-md-8" />
                <x-champ nom="piece" label="Joindre le scan (PDF, JPG, PNG)" type="file" col="col-md-4" />
            </div>
            @foreach ($s?->fichiers ?? [] as $f)<div><a href="{{ route('fichiers.voir', $f) }}" target="_blank"><i class="fas fa-file"></i> {{ basename($f->chemin) }}</a></div>@endforeach
        </x-carte>
        @if ($modifiable)<button class="btn btn-primary mb-3" type="submit"><i class="fas fa-save"></i> Enregistrer</button>@endif
    </fieldset>
</form>


<x-modale id="operateur-rapide" titre="Nouvel opérateur" :action="route('operateurs.rapide', 'operateurs')">
    <x-champ nom="type_personne" label="Type de personne" type="select" :options="['etablissement' => 'Établissement', 'particulier' => 'Particulier']" valeur="etablissement" :vide="false" />
    <x-champ nom="raison_sociale" label="Raison sociale ou nom" requis />
    <x-champ nom="civilite_directeur" label="Civilité" type="select" :options="['Monsieur' => 'Monsieur', 'Madame' => 'Madame']" />
    <x-champ nom="nom_directeur" label="Nom du directeur" />
    <x-champ nom="telephone" label="Téléphone" />
    <x-champ nom="domicile" label="Domicile" />
</x-modale>
@endsection
@push('scripts')
<script>
$(function () {
    $('#operateur-rapide form').on('ajax:succes', function (e, r) {
        const o = new Option(r.data.libelle, r.data.id, true, true);
        $('#fiche select[name="operateur_id"]').append(o).trigger('change');
        this.reset();
    });
});
</script>
@endpush
