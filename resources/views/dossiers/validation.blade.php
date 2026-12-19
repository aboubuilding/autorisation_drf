@extends('layouts.app')
@section('titre', 'À vérifier et à valider')
@section('icone', 'fa-stamp')
@section('contenu')
<div class="row">
    <div class="col-lg-3">
        <x-carte titre="Dossiers en attente">
            <div class="btn-group btn-group-sm mb-2">
                <a class="btn btn-outline-secondary {{ request('famille') ? '' : 'active' }}" href="{{ route('validation.index') }}">Tous</a>
                <a class="btn btn-outline-secondary {{ request('famille') === 'transport' ? 'active' : '' }}" href="{{ route('validation.index', ['famille' => 'transport']) }}">Transports</a>
                <a class="btn btn-outline-secondary {{ request('famille') === 'coupe' ? 'active' : '' }}" href="{{ route('validation.index', ['famille' => 'coupe']) }}">Coupe</a>
            </div>
            <div class="list-group">
                @forelse ($file as $x)
                    <a class="list-group-item list-group-item-action {{ $d && $d->is($x) ? 'active' : '' }}" href="{{ route('validation.index', ['dossier' => $x->famille().'-'.$x->id, 'famille' => request('famille')]) }}">
                        {{ $x->type->libelle }}<br><small>#{{ $x->id }} — {{ $x->statut->value === 'a_verifier' ? ($x->verifie ? 'À valider' : 'À vérifier') : 'Brouillon (un niveau)' }}</small>
                    </a>
                @empty
                    <p class="drf-vide">Aucun dossier en attente.</p>
                @endforelse
            </div>
        </x-carte>
    </div>
    <div class="col-lg-9">
        @if ($d)
            <div class="mb-3">@include('dossiers.actions')</div>
            @if ($erreurs)<div class="alert alert-danger"><ul class="mb-0">@foreach ($erreurs as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
            @if ($avertissements)<div class="alert alert-warning"><ul class="mb-0">@foreach ($avertissements as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
            <x-carte titre="Résumé">@include('dossiers.resume')</x-carte>
            @if ($cumuls !== null)<x-carte titre="Cumuls avant et après">@include('dossiers.cumuls')</x-carte>@endif
            <x-carte titre="Aperçu du document"><iframe class="apercu" title="Aperçu" src="{{ route('dossiers.pdf', [$d->famille(), $d->id]) }}"></iframe></x-carte>
            <x-carte titre="Historique des commentaires">@include('dossiers.historique')</x-carte>
        @else
            <x-carte><p class="drf-vide">Sélectionnez un dossier.</p></x-carte>
        @endif
    </div>
</div>
@endsection
