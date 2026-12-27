@extends('layouts.app')
@section('titre', $a ? 'Modifier le brouillon n° '.$a->id : 'Nouvelle autorisation de coupe ou de dégagement')
@section('icone', 'fa-tree')
@section('fil', 'Autorisations de coupe')
@php
    $lignesEssences = $a ? $a->essences->map->only(['essence_id', 'nb_pieds', 'volume_m3'])->all() : [[]];
    $refs = $a ? $a->references->map(fn ($r) => ['nature' => $r->nature->value, 'numero' => $r->numero, 'date_reference' => $r->date_reference?->toDateString(), 'structure_emettrice_id' => $r->structure_emettrice_id, 'avis' => $r->avis])->all() : [['nature' => 'demande']];
@endphp
@section('contenu')
@include('dossiers.etapes', ['etapes' => ['Type et classement', 'Bénéficiaire', 'Références « Vu »', 'Objet', 'Récapitulatif']])
<form method="POST" action="{{ $a ? route('coupes.update', $a) : route('coupes.store') }}" data-ajax id="assistant" novalidate>
    @csrf @if ($a) @method('PUT') <input type="hidden" name="coupe_id" value="{{ $a->id }}"> @endif

    <x-carte class="etape-panneau active" data-etape="1" titre="1. Type et classement">
        <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label" for="type">Type <span class="drf-requis">*</span></label>
                <select class="form-select" id="type" name="type_autorisation_id" required>
                    <option value="">— Choisir —</option>
                    @foreach ($types as $ty)<option value="{{ $ty->id }}" @selected(($a?->type_autorisation_id ?? request()->integer('type')) == $ty->id) data-renouvellement="{{ $ty->champ('renouvellement') ? 1 : 0 }}" data-classement="{{ $ty->classement }}">{{ $ty->libelle }}</option>@endforeach
                </select></div>
            <x-champ nom="classement" label="Classement" type="select" :options="['BN' => 'BN', 'Teck' => 'Teck']" :valeur="$a?->donnees['classement'] ?? null" id="classement" />
            <div class="col-12" id="bloc-origine">
                <div class="row"><x-champ nom="autorisation_origine_id" label="Autorisation d’origine (renouvellement)" type="select" :options="$origines" :valeur="$a?->autorisation_origine_id" col="col-md-6" /></div>
            </div>
            @foreach ($types as $ty)
                @foreach ((array) $ty->champ('champs', []) as $champ)
                    <div class="col-md-6 mb-3 champ-type" data-type="{{ $ty->id }}">
                        <label class="form-label">{{ $champ['libelle'] }} @if (! empty($champ['requis']))<span class="drf-requis">*</span>@endif</label>
                        <input class="form-control" type="{{ $champ['type'] }}" name="donnees[{{ $champ['cle'] }}]" value="{{ $a?->donnees[$champ['cle']] ?? '' }}">
                    </div>
                @endforeach
            @endforeach
        </div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="2" titre="2. Bénéficiaire">
        <div class="row">
            <x-champ nom="beneficiaire_id" label="Bénéficiaire (particulier ou établissement)" type="select" :options="$beneficiaires" :valeur="$a?->beneficiaire_id" col="col-md-8" id="beneficiaire" />
            <div class="col-md-4 mb-3 d-flex align-items-end">@can('operateurs.gerer')<button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#operateur-rapide" data-action="{{ route('operateurs.rapide', 'operateurs') }}"><i class="fas fa-user-plus"></i> Nouveau bénéficiaire</button>@endcan</div>
        </div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="3" titre="3. Références « Vu » (ordre de saisie)">
        <div class="alert alert-info">Texte fixe ajouté après la demande : Vu le {{ config('drf.decret_coupe') }}.</div>
        <x-repeteur nom="references" ajouter="Ajouter une référence" :ordonnable="true">
            <x-slot:modele>@include('dossiers.reference', ['i' => '__INDEX__', 'ref' => []])</x-slot:modele>
            @foreach ($refs as $i => $ref)@include('dossiers.reference', ['i' => $i, 'ref' => $ref])@endforeach
        </x-repeteur>
        <div class="row mt-3"><x-champ nom="structures" label="Structures en copie (selon la zone)" type="select" :options="$structures" multiple :valeur="$a ? $a->structures->pluck('structure_id')->all() : []" col="col-12" /></div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="4" titre="4. Objet">
        <x-repeteur nom="essences" :minimum="1" ajouter="Ajouter une essence">
            <x-slot:modele>@include('coupes.essence', ['i' => '__INDEX__', 'l' => []])</x-slot:modele>
            @foreach ($lignesEssences as $i => $l)@include('coupes.essence', ['i' => $i, 'l' => $l])@endforeach
        </x-repeteur>
        <div class="row mt-3">
            <x-champ nom="nb_pieds" label="Nombre total de pieds" type="number" :valeur="$a?->nb_pieds" col="col-md-4" />
            <x-champ nom="volume_m3" label="Volume total (m³)" type="number" step="0.001" :valeur="$a?->volume_m3" col="col-md-4" />
            <x-champ nom="superficie_ha" label="Superficie (ha)" type="number" step="0.01" :valeur="$a?->superficie_ha" col="col-md-4" />
            <x-champ nom="donnees[localite]" label="Localité" :valeur="$a?->donnees['localite'] ?? null" col="col-md-4" />
            <x-champ nom="lieu_dit" label="Lieu-dit" :valeur="$a?->lieu_dit" col="col-md-4" />
            <x-champ nom="commune" label="Commune" :valeur="$a?->commune" col="col-md-4" />
            <x-champ nom="prefecture" label="Préfecture" :valeur="$a?->prefecture" col="col-md-4" />
            <x-champ nom="region" label="Région" :valeur="$a?->region" col="col-md-4" />
            <x-champ nom="direction_id" label="Direction préfectorale" type="select" :options="\App\Models\StructureSuivi::where('nature', 'direction_prefectorale')->where('actif', true)->orderBy('prefecture')->pluck('intitule', 'id')->all()" :valeur="$a?->direction_id" col="col-md-4" aide="Laissée vide : celle de la préfecture saisie." />
            <x-champ nom="plantation_privee" label="Plantation privée" type="checkbox" :valeur="$a?->plantation_privee" col="col-md-4" />
        </div>
    </x-carte>

    <x-carte class="etape-panneau" data-etape="5" titre="5. Récapitulatif"><div id="recap"></div></x-carte>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-outline-secondary" id="precedent"><i class="fas fa-arrow-left"></i> Précédent</button>
        <button type="button" class="btn btn-primary" id="suivant">Suivant <i class="fas fa-arrow-right"></i></button>
        <button type="submit" class="btn btn-outline-primary" name="suite" value="brouillon">Enregistrer en brouillon</button>
        @can('dossier.decider')
            <button type="submit" class="btn btn-success final" name="suite" value="valider" data-confirmer="Enregistrer et valider ? Le numéro sera attribué et le dossier compté."><i class="fas fa-check"></i> Enregistrer et valider</button>
        @endcan
        <button type="submit" class="btn btn-outline-success final" name="suite" value="imprimer" data-confirmer="Établir et imprimer ? Le numéro sera attribué et le document ne sera plus modifiable."><i class="fas fa-print"></i> Enregistrer et imprimer</button>
        <a class="btn btn-link text-danger" href="{{ route('coupes.index') }}">Abandonner la saisie</a>
    </div>
</form>

<x-modale id="operateur-rapide" titre="Nouveau bénéficiaire" :action="route('operateurs.rapide', 'operateurs')">
    <x-champ nom="type_personne" label="Type de personne" type="select" :options="['particulier' => 'Particulier', 'etablissement' => 'Établissement']" valeur="particulier" :vide="false" />
    <x-champ nom="raison_sociale" label="Nom ou raison sociale" requis />
    <x-champ nom="civilite_directeur" label="Civilité" type="select" :options="['Monsieur' => 'Monsieur', 'Madame' => 'Madame']" />
    <x-champ nom="qualite" label="Qualité (ex. exploitant)" />
    <x-champ nom="domicile" label="Domicile" />
    <x-champ nom="telephone" label="Téléphone" />
    <x-champ nom="telephone_2" label="Second téléphone" />
</x-modale>
@endsection
@push('scripts')
<script src="{{ asset('js/assistant.js') }}?v={{ filemtime(public_path('js/assistant.js')) }}"></script>
<script>ASSISTANT.coupe({ urlRecap: @json(route('coupes.recapitulatif')) });</script>
@endpush
