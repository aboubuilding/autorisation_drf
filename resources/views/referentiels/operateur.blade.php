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
        @php
            // Quotas par dossier : quota, transporté (autorisations établies), restant
            $soldes = \Illuminate\Support\Facades\DB::table('v_solde_importation')->whereIn('autorisation_importation_id', $o->sources->pluck('id'))
                ->groupBy('autorisation_importation_id')->selectRaw('autorisation_importation_id as id, SUM(quantite_autorisee) as quota, SUM(quantite_transportee) as transporte, SUM(restant) as disponible')
                ->get()->keyBy('id');
        @endphp
        <x-carte titre="Dossiers et quotas" icone="fa-file-import">
            <x-table-drf :lignes="$o->sources" :actions="false">
                <x-slot:entetes><th>Dossier</th><th>Type</th><th class="text-end">Quota</th><th class="text-end">Transporté</th><th class="text-end">Restant</th></x-slot:entetes>
                @foreach ($o->sources as $s)
                    @php $q = $soldes[$s->id] ?? null; @endphp
                    <tr data-href="{{ route('sources.show', $s) }}"><td>{{ $s->reference }}<div><x-badge-statut :statut="$s->statut" /> <span class="sous-texte">@date($s->date_autorisation)</span></div></td><td>{{ $s->type->libelle }}</td>
                        <td class="text-end">@nombre($q->quota ?? 0)</td><td class="text-end">@nombre($q->transporte ?? 0)</td>
                        <td class="text-end">@nombre($q->disponible ?? 0)@if ($q && (int) $q->disponible <= 0)<div><span class="badge text-bg-danger">Épuisé</span></div>@endif</td></tr>
                @endforeach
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
