@extends('layouts.app')
@section('titre', $o->raison_sociale)
@section('icone', 'fa-people-group')
@section('fil', 'Référentiels | Opérateurs')
@section('contenu')
<div class="row">
    <div class="col-lg-4">
        <x-carte titre="Identité" icone="fa-id-card">
            <dl class="drf-fiche">
                <dt>Type</dt><dd>{{ $o->estParticulier() ? 'Particulier' : 'Établissement' }}</dd>
                <dt>Directeur</dt><dd>{{ trim($o->civilite_directeur.' '.$o->nom_directeur) ?: '—' }}</dd>
                <dt>Qualité</dt><dd>{{ $o->qualite ?: '—' }}</dd>
                <dt>Téléphones</dt><dd>{{ collect([$o->telephone, $o->telephone_2])->filter()->implode(' / ') ?: '—' }}</dd>
                <dt>Domicile</dt><dd>{{ $o->domicile ?: '—' }}</dd>
                <dt>Sous couvert de</dt><dd>{{ $o->sous_couvert_de ?: '—' }}</dd>
                <dt>Adresse</dt><dd>{{ $o->adresse ?: '—' }}</dd>
                <dt>E-mail</dt><dd>{{ $o->email ?: '—' }}</dd>
            </dl>
        </x-carte>
        @can('operateurs.gerer')
            <x-carte titre="Fusionner un doublon" icone="fa-code-merge">
                <form method="POST" action="{{ route('operateurs.fusionner', $o) }}" data-ajax data-confirmer="Fusionner définitivement cet opérateur dans celui choisi ?">
                    @csrf
                    <x-champ nom="cible_id" label="Conserver l’opérateur" type="select" :options="$autres" requis col="col-12" />
                    <button class="btn btn-outline-danger" type="submit">Fusionner</button>
                </form>
            </x-carte>
        @endcan
    </div>
    <div class="col-lg-8">
        <x-carte titre="Dossiers source" icone="fa-file-import">
            <x-table-drf :lignes="$o->sources" :actions="false">
                <x-slot:entetes><th>Référence</th><th>Type</th><th>Date</th><th>Statut</th></x-slot:entetes>
                @foreach ($o->sources as $s)<tr data-href="{{ route('sources.show', $s) }}"><td>{{ $s->reference }}</td><td>{{ $s->type->libelle }}</td><td>@date($s->date_autorisation)</td><td><x-badge-statut :statut="$s->statut" /></td></tr>@endforeach
            </x-table-drf>
        </x-carte>
        <x-carte titre="Autorisations" icone="fa-file-lines">
            <x-table-drf :lignes="$o->transports->concat($o->coupes)" :actions="false">
                <x-slot:entetes><th>Numéro</th><th>Type</th><th>Date de signature</th><th>Statut</th></x-slot:entetes>
                @foreach ($o->transports->concat($o->coupes) as $d)<tr data-href="{{ route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d) }}"><td>{{ $d->libelleNumero() }}</td><td>{{ $d->type->libelle }}</td><td>@date($d->date_signature)</td><td><x-badge-statut :statut="$d->statut" /></td></tr>@endforeach
            </x-table-drf>
        </x-carte>
    </div>
</div>
@endsection
