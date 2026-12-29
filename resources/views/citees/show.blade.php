@extends('layouts.app')
@php use App\Support\Format; $coupe = $citee->nature === 'coupe'; @endphp
@section('titre', \App\Models\AutorisationCitee::NATURES[$citee->nature].' '.$citee->reference())
@section('icone', $coupe ? 'fa-tree' : 'fa-file-import')
@section('fil', $coupe ? 'Autorisations de coupe' : 'Importations et quotas')
@section('actions')
    <a class="btn btn-outline-primary" href="{{ route('citees.index', ['nature' => $citee->nature] + ($coupe ? ['famille' => 'coupe'] : [])) }}"><i class="fas fa-arrow-left"></i> Retour</a>
    @if ($citee->coupe)@can('view', $citee->coupe)<a class="btn btn-primary" href="{{ route('coupes.show', $citee->coupe) }}"><i class="fas fa-tree"></i> Voir l’acte de coupe</a>@endcan @endif
@endsection
@section('contenu')
    <div class="row g-3">
        <div class="col-xl-5">
            <x-carte titre="Autorisation citée" icone="fa-circle-info">
                <dl class="row mb-0">
                    <dt class="col-sm-5">Numéro</dt><dd class="col-sm-7">{{ $citee->libelleNumero() }}</dd>
                    <dt class="col-sm-5">Date</dt><dd class="col-sm-7">{{ $citee->date_autorisation ? Format::dateLongue($citee->date_autorisation) : 'non citée' }}</dd>
                    <dt class="col-sm-5">{{ $coupe ? 'Bénéficiaire' : 'Opérateur' }}</dt><dd class="col-sm-7">{{ $citee->beneficiaire ?: '—' }}</dd>
                    <dt class="col-sm-5">Type de transport</dt><dd class="col-sm-7">{{ $citee->type?->libelle ?? '—' }}</dd>
                    <dt class="col-sm-5">Transports liés</dt><dd class="col-sm-7">{{ $citee->nb_transports }}@if ($citee->premier_transport) — du {{ Format::date($citee->premier_transport) }} au {{ Format::date($citee->dernier_transport) }}@endif</dd>
                    <dt class="col-sm-5">Document</dt>
                    <dd class="col-sm-7">
                        @if ($citee->coupe)
                            Acte de coupe dans l’application : {{ $citee->coupe->type->libelle }}, {{ $citee->coupe->beneficiaire?->raison_sociale }}, signé le {{ Format::date($citee->coupe->date_signature) }}
                            <div class="sous-texte">Rattaché d’après le nom du bénéficiaire et la date{{ $citee->ecart_jours ? ' (écart de '.$citee->ecart_jours.' jour'.($citee->ecart_jours > 1 ? 's' : '').')' : '' }} : à vérifier.</div>
                        @elseif ($coupe)
                            Non trouvé dans l’application : l’autorisation est seulement citée par les transports.
                        @else
                            Le Drive ne contient pas les autorisations d’importation : celle-ci est reconstituée à partir des transports qui la citent.
                        @endif
                    </dd>
                </dl>
            </x-carte>
            <x-carte titre="Quota" icone="fa-gauge">
                @php $pc = $citee->taux(); @endphp
                <p class="mb-2"><span class="badge text-bg-{{ $citee->couleurQuota() }} badge-quota">{{ $citee->libelleQuota() }}</span></p>
                <dl class="row mb-2">
                    <dt class="col-sm-5">Quantité autorisée</dt><dd class="col-sm-7">{{ $citee->quantite_autorisee !== null ? Format::nombre($citee->quantite_autorisee) : 'non indiquée par les transports' }}</dd>
                    <dt class="col-sm-5">Transportée</dt><dd class="col-sm-7">@nombre($citee->quantite_transportee){{ $pc !== null ? ' ('.$pc.' %)' : '' }}</dd>
                    <dt class="col-sm-5">Restante</dt><dd class="col-sm-7">{{ $citee->quantite_restante !== null ? Format::nombre($citee->quantite_restante) : '—' }}</dd>
                </dl>
                @if ($pc !== null)<div class="jauge mb-2"><span style="width: {{ min(100, $pc) }}%"></span></div>@endif
                <p class="sous-texte mb-0">D’après les autorisations de transport : la « quantité totale » qu’elles indiquent, le cumul « déjà transporté » et le restant du dernier transport. Les transports invalidés ne comptent pas ; un renouvellement (nouvelle quantité totale) ouvre une nouvelle série.</p>
            </x-carte>
            <x-carte titre="Quittances" icone="fa-receipt">
                @if ($citee->quittances)
                    <ul class="mb-0">@foreach ($citee->quittances as $q)<li>N° {{ $q['numero'] }}@if ($q['date']) du {{ Format::date($q['date']) }}@endif</li>@endforeach</ul>
                @else
                    <p class="drf-vide mb-0">Aucune quittance citée par les transports liés.</p>
                @endif
            </x-carte>
        </div>
        <div class="col-xl-7">
            <x-carte titre="Autorisations de transport liées" icone="fa-truck">
                <x-table-drf :lignes="$transports" :actions="false" vide="Aucune autorisation de transport liée.">
                    <x-slot:entetes><th>Numéro · date</th><th>Opérateur</th><th class="text-end">Total · déjà · transporté · restant</th><th>Quittance</th><th>Statut</th></x-slot:entetes>
                    @foreach ($transports as $t)
                        <tr data-href="{{ route('transports-historiques.show', $t) }}">
                            <td><a href="{{ route('transports-historiques.show', $t) }}">{{ $t->numero ?: 'Sans numéro' }}</a><div class="sous-texte">{{ $t->date_signature ? Format::date($t->date_signature) : ($t->date_reference ? 'pièce du '.Format::date($t->date_reference) : ($t->annee ?? '—')) }}</div></td>
                            <td>{{ \Illuminate\Support\Str::limit($t->beneficiaire, 50) }}<div class="sous-texte">{{ $t->type?->libelle }}</div></td>
                            <td class="text-end">{{ collect([$t->quantite_totale, $t->quantite_deja, $t->quantite_transportee ?? $t->nb_produits, $t->quantite_restante])->map(fn ($v) => $v === null ? '—' : Format::nombre($v))->implode(' · ') }}</td>
                            <td>{{ $t->quittance_numero ? 'N° '.$t->quittance_numero : '—' }}<div class="sous-texte">{{ $t->quittance_date ? Format::date($t->quittance_date) : '' }}</div></td>
                            <td>@if ($t->valide)<span class="badge text-bg-success">Valide</span>@else<span class="badge text-bg-danger">Invalidé</span>@endif</td>
                        </tr>
                    @endforeach
                </x-table-drf>
            </x-carte>
        </div>
    </div>
@endsection
