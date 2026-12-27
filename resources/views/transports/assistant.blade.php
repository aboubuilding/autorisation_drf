@extends('layouts.app')
@section('titre', $t ? 'Modifier le brouillon n° '.$t->id : 'Nouvelle autorisation de transport')
@section('icone', 'fa-truck')
@section('fil', 'Autorisations de transport')
@php
    $typeChoisi = $t?->type_transport_id ?? $sources->firstWhere('id', $sourceId)?->type_transport_id ?? (request()->integer('type') ?: null) ?? ($types->count() === 1 ? $types->first()->id : null);
    $refs = $t ? $t->references->map(fn ($r) => ['nature' => $r->nature->value, 'numero' => $r->numero, 'date_reference' => $r->date_reference?->toDateString(), 'structure_emettrice_id' => $r->structure_emettrice_id, 'avis' => $r->avis])->all() : [];
@endphp
@section('contenu')
@include('dossiers.etapes', ['etapes' => ['Type et importation', 'Quittance', 'Produits et quantités', 'Itinéraire', 'Récapitulatif']])
<form method="POST" action="{{ $t ? route('transports.update', $t) : route('transports.store') }}" data-ajax id="assistant" novalidate>
    @csrf @if ($t) @method('PUT') <input type="hidden" name="transport_id" value="{{ $t->id }}"> @endif

    <x-carte class="etape-panneau active" data-etape="1" titre="1. Type et autorisation d’importation">
        <div class="row">
            <div class="col-md-5 mb-3"><label class="form-label" for="type">Type de transport</label>
                <select class="form-select" id="type">
                    <option value="">— Choisir —</option>
                    @foreach ($types as $ty)<option value="{{ $ty->id }}" @selected($typeChoisi == $ty->id) data-defaut="{{ $ty->champ('structure_defaut') }}" data-references="{{ $ty->champ('references') ? 1 : 0 }}">{{ $ty->libelle }}</option>@endforeach
                </select></div>
            <div class="col-md-7 mb-3"><label class="form-label" for="source">Autorisation d’importation ouverte <span class="drf-requis">*</span></label>
                <select class="form-select" name="autorisation_importation_id" id="source" required>
                    <option value="">— Choisir —</option>
                    @foreach ($sources as $s)<option value="{{ $s->id }}" data-parent="{{ $s->type_transport_id }}" @selected($sourceId == $s->id)>{{ $s->operateur->raison_sociale }} — {{ $s->reference }}</option>@endforeach
                </select></div>
        </div>
        <div class="alert alert-info d-none" id="sans-importation" role="status">
            <i class="fas fa-circle-info"></i> Aucune autorisation d’importation ouverte pour ce type de transport. Le transport consomme le quota d’une importation :
            @can('sources.gerer')<a href="{{ route('sources.create') }}" data-lien-importation>enregistrez d’abord l’autorisation d’importation</a>.@else demandez son enregistrement à l’administrateur.@endcan
        </div>
        <div id="jauges"></div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="2" titre="2. Quittance">
        <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label" for="quittance">Quittance existante</label>
                <select class="form-select" name="quittance_id" id="quittance" data-choix="{{ $t?->quittance_id }}"><option value="">— Aucune / en créer une —</option></select></div>
        </div>
        <div class="row" id="quittance-nouvelle">
            <x-champ nom="quittance_numero" label="Nouvelle quittance : numéro" col="col-md-4" />
            <x-champ nom="quittance_date" label="Date" type="date" col="col-md-4" />
            <x-champ nom="quittance_montant" label="Montant (FCFA)" type="number" col="col-md-4" />
        </div>
        <div id="bloc-references">
            <h3 class="h6">Références complémentaires (constat, confirmation…)</h3>
            <x-repeteur nom="references" ajouter="Ajouter une référence" :ordonnable="true">
                <x-slot:modele>@include('dossiers.reference', ['i' => '__INDEX__', 'ref' => []])</x-slot:modele>
                @foreach ($refs as $i => $ref)@include('dossiers.reference', ['i' => $i, 'ref' => $ref])@endforeach
            </x-repeteur>
        </div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="3" titre="3. Produits et quantités">
        <div class="table-responsive"><table class="table align-middle">
            <thead><tr><th>Produit</th><th class="text-end">Autorisé</th><th class="text-end">Déjà transporté</th><th class="text-end">Restant</th><th style="width: 180px">Quantité à transporter</th><th class="text-end">Restant après</th></tr></thead>
            <tbody id="lignes"></tbody>
            <tfoot><tr><th colspan="4">Total de ce transport</th><th id="total-saisi">0</th><th></th></tr></tfoot>
        </table></div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="4" titre="4. Itinéraire, véhicule et suivi">
        <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label" for="itineraire">Itinéraire modèle</label>
                <select class="form-select" name="itineraire_id" id="itineraire">
                    <option value="">— Saisie libre —</option>
                    @foreach ($itineraires as $it)<option value="{{ $it->id }}" data-texte="{{ $it->texte_complet }}" data-type="{{ $it->type_transport_id }}" @selected($t?->itineraire_id == $it->id)>{{ $it->libelle }}</option>@endforeach
                </select></div>
            <x-champ nom="vehicule" label="Véhicule (facultatif)" :valeur="$t?->vehicule" />
            <x-champ nom="itineraire_texte" label="Itinéraire (modifiable)" type="textarea" :valeur="$t?->itineraire_texte" col="col-12" />
            <x-champ nom="prefecture_suivi_id" label="Préfecture de suivi" type="select" :options="$prefectures" :valeur="$t?->prefecture_suivi_id" id="prefecture" />
            <x-champ nom="structures" label="Autres structures (direction régionale, secteur ODEF)" type="select" :options="$structures" multiple
                     :valeur="$t ? $t->structures->pluck('structure_id')->reject(fn ($id) => $id == $t->prefecture_suivi_id)->values()->all() : []" />
        </div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="5" titre="5. Récapitulatif">
        <div id="recap"><p class="drf-vide">Le récapitulatif est calculé à l’ouverture de cette étape.</p></div>
    </x-carte>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-outline-secondary" id="precedent"><i class="fas fa-arrow-left"></i> Précédent</button>
        <button type="button" class="btn btn-primary" id="suivant">Suivant <i class="fas fa-arrow-right"></i></button>
        <button type="submit" class="btn btn-outline-primary" name="suite" value="brouillon">Enregistrer en brouillon</button>
        @can('dossier.decider')
            <button type="submit" class="btn btn-success final" name="suite" value="valider" data-confirmer="Enregistrer et valider ? Le numéro sera attribué et le dossier compté."><i class="fas fa-check"></i> Enregistrer et valider</button>
        @endcan
        <button type="submit" class="btn btn-outline-success final" name="suite" value="imprimer" data-confirmer="Établir et imprimer ? Le numéro sera attribué et le document ne sera plus modifiable."><i class="fas fa-print"></i> Enregistrer et imprimer</button>
        <a class="btn btn-link text-danger" href="{{ route('transports.index') }}">Abandonner la saisie</a>
    </div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/assistant.js') }}?v={{ filemtime(public_path('js/assistant.js')) }}"></script>
<script>
ASSISTANT.transport({
    urlSource: @json(route('transports.source', '__ID__')),
    urlRecap: @json(route('transports.recapitulatif')),
    transport: @json($t?->id),
    quantites: @json($t ? (object) $t->lignes->pluck('quantite', 'produit_id')->all() : (object) []),
});
</script>
@endpush
