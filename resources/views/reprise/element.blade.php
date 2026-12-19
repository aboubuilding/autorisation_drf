@extends('layouts.app')
@section('titre', $element->nom_fichier)
@section('icone', 'fa-magnifying-glass')
@section('fil', 'Reprise de l’historique | Vérification')
@section('actions')<a class="btn btn-outline-secondary" href="{{ route('reprise.document', [$element, 'format' => 'original']) }}">Télécharger l’original</a>@endsection
@section('contenu')
<div class="deux-volets">
    <div>
        @if ($erreur)<div class="alert alert-danger">{{ $erreur }}</div>@endif
        @if ($pdf && $lu)<iframe class="apercu" title="Document" src="{{ route('reprise.document', $element) }}"></iframe>
        @elseif ($lu)
            <div class="document-lu">
                @foreach ($lu['paragraphes'] as $p)
                    @php $html = e($p); foreach ($lu['surlignes'] as $z) { $html = str_replace(e($z), '<mark>'.e($z).'</mark>', $html); } @endphp
                    <p>{!! $html !!}</p>
                @endforeach
            </div>
        @else<p class="drf-vide">Aperçu indisponible.</p>@endif
    </div>
    <div>
        <p><x-badge-statut :statut="$element->statut" /> Score de confiance : <strong>{{ $element->score_confiance ?? '—' }}</strong></p>
        @foreach ($element->anomalies ?? [] as $a)<div class="alert alert-warning py-1">{{ $a }}</div>@endforeach
        @if ($element->message_erreur)<div class="alert alert-secondary">{{ $element->message_erreur }}</div>@endif
        <form method="POST" action="{{ route('reprise.corriger', $element) }}" data-ajax class="row" novalidate>
            @csrf
            <x-champ nom="type_id" label="Type" type="select" :options="$types" :valeur="$d['type_id'] ?? null" />
            <x-champ nom="numero" label="Numéro" type="number" :valeur="$d['numero'] ?? null" />
            <x-champ nom="date_signature" label="Date" type="date" :valeur="$d['date_signature'] ?? null" />
            <x-champ nom="operateur" label="Opérateur ou bénéficiaire" :valeur="$d['operateur'] ?? null" />
            <x-champ nom="reference" label="Importation (référence)" :valeur="$d['reference'] ?? null" />
            <x-champ nom="date_importation" label="Date de l’importation" type="date" :valeur="$d['date_importation'] ?? null" />
            <x-champ nom="quittance" label="Quittance" :valeur="$d['quittance'] ?? null" />
            <x-champ nom="date_quittance" label="Date de la quittance" type="date" :valeur="$d['date_quittance'] ?? null" />
            <x-champ nom="itineraire" label="Itinéraire" type="textarea" :valeur="$d['itineraire'] ?? null" col="col-12" />
            <x-champ nom="nb_pieds" label="Nombre de pieds (coupe)" type="number" :valeur="$d['nb_pieds'] ?? null" />
            <x-champ nom="total_lu" label="Total lu dans le document" type="number" :valeur="$d['total_lu'] ?? null" />
            <div class="col-12"><table class="table table-sm"><thead><tr><th>Produit</th><th>Transporté</th><th>Autorisé à l’importation</th></tr></thead><tbody>
                @foreach ($produits as $p)<tr><td>{{ $p->libelle_court }}</td>
                    <td><input type="number" min="0" class="form-control form-control-sm" aria-label="Transporté" name="lignes[{{ $p->code }}]" value="{{ $d['lignes'][$p->code] ?? '' }}"></td>
                    <td><input type="number" min="0" class="form-control form-control-sm" aria-label="Autorisé" name="autorisees[{{ $p->code }}]" value="{{ $d['autorisees'][$p->code] ?? '' }}"></td></tr>@endforeach
            </tbody></table></div>
            @if ($element->statut->value !== 'valide')
            <div class="col-12 d-flex flex-wrap gap-2">
                <button class="btn btn-outline-primary" type="submit">Enregistrer les corrections</button>
                <button class="btn btn-success" type="submit" formaction="{{ route('reprise.valider', $element) }}">Valider et suivant</button>
                <button class="btn btn-outline-success" type="submit" formaction="{{ route('reprise.valider', [$element, 'retenir' => 1]) }}">Retenir cette version</button>
                <button class="btn btn-outline-danger" type="button" data-action-url="{{ route('reprise.rejeter', $element) }}" data-motif="Motif du rejet">Rejeter</button>
                <button class="btn btn-outline-secondary" type="button" data-action-url="{{ route('reprise.doublon', $element) }}" data-confirmer="Marquer ce document comme doublon ?">Marquer doublon</button>
            </div>
            @endif
        </form>
    </div>
</div>
@endsection
