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
            @php
                $famille = ! empty($d['type_id']) ? \App\Models\TypeAutorisation::find($d['type_id'])?->famille->value : null;
            @endphp
            <x-champ nom="numero" label="Numéro" type="number" :valeur="$d['numero'] ?? null" col="col-md-6" />
            <x-champ nom="date_signature" label="Date de saisie du document" type="date" :valeur="$d['date_signature'] ?? null" col="col-md-6" />
            <div class="col-12 form-text mb-2">
                @if ($proposition && empty($element->donnees_extraites['numero']))Aucun numéro dans le document : saisissez-le s’il est connu, sinon laissez vide (il pourra être renseigné plus tard).@endif
                @if ($proposition && ($proposition['cree'] || $proposition['modifie']))Fichier Word créé le {{ \App\Support\Format::date($proposition['cree']) ?: '—' }}, modifié le {{ \App\Support\Format::date($proposition['modifie']) ?: '—' }}.@endif
                Videz le numéro et la date pour reprendre le document en brouillon.
            </div>
            <x-champ nom="operateur" label="Opérateur ou bénéficiaire" :valeur="$d['operateur'] ?? null" col="col-12" />
            @if ($famille !== 'transport')
                <x-champ nom="qualite" label="Profession ou qualité" :valeur="$d['qualite'] ?? null" col="col-md-6" />
                <x-champ nom="telephone" label="Téléphone" :valeur="$d['telephone'] ?? null" col="col-md-6" />
                <x-champ nom="domicile" label="Domicile" :valeur="$d['domicile'] ?? null" col="col-md-6" />
                <x-champ nom="sous_couvert" label="Sous couvert de" :valeur="$d['sous_couvert'] ?? null" col="col-md-6" />
                <x-champ nom="essence_id" label="Essence" type="select" :options="$essences" :valeur="$d['essence_id'] ?? null" col="col-md-6" />
                <x-champ nom="nb_pieds" label="Nombre de pieds" type="number" :valeur="$d['nb_pieds'] ?? null" col="col-md-6" />
                <x-champ nom="volume_m3" label="Volume (m³)" type="number" step="0.001" :valeur="$d['volume_m3'] ?? null" col="col-md-6" />
                <x-champ nom="superficie_ha" label="Superficie (ha)" type="number" step="0.01" :valeur="$d['superficie_ha'] ?? null" col="col-md-6" />
                <x-champ nom="localite" label="Localité" :valeur="$d['localite'] ?? null" col="col-md-6" />
                <x-champ nom="lieu_dit" label="Lieu-dit" :valeur="$d['lieu_dit'] ?? null" col="col-md-6" />
                <x-champ nom="commune" label="Commune" :valeur="$d['commune'] ?? null" col="col-md-4" />
                <x-champ nom="prefecture" label="Préfecture" :valeur="$d['prefecture'] ?? null" col="col-md-4" />
                <x-champ nom="region" label="Région" :valeur="$d['region'] ?? null" col="col-md-4" />
                @if (! empty($d['references']))
                    <div class="col-12 mb-3"><div class="form-label">Références « Vu »</div>
                        @foreach ($d['references'] as $i => $r)
                            <div class="row g-2 mb-1">
                                <div class="col-md-5"><select class="form-select form-select-sm" name="references[{{ $i }}][nature]" aria-label="Nature">@foreach (\App\Enums\NatureReference::cases() as $n)<option value="{{ $n->value }}" @selected($r['nature'] === $n->value)>{{ $n->libelle() }}</option>@endforeach</select></div>
                                <div class="col-md-4"><input class="form-control form-control-sm" name="references[{{ $i }}][numero]" value="{{ $r['numero'] ?? '' }}" placeholder="Numéro" aria-label="Numéro de la référence"></div>
                                <div class="col-md-3"><input class="form-control form-control-sm" type="date" name="references[{{ $i }}][date_reference]" value="{{ $r['date_reference'] ?? '' }}" aria-label="Date de la référence"></div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
            @if ($famille !== 'coupe')
                <x-champ nom="reference" label="Importation (référence)" :valeur="$d['reference'] ?? null" col="col-md-6" />
                <x-champ nom="date_importation" label="Date de l’importation" type="date" :valeur="$d['date_importation'] ?? null" col="col-md-6" />
                <x-champ nom="quittance" label="Quittance" :valeur="$d['quittance'] ?? null" col="col-md-6" />
                <x-champ nom="date_quittance" label="Date de la quittance" type="date" :valeur="$d['date_quittance'] ?? null" col="col-md-6" />
                <x-champ nom="itineraire" label="Itinéraire" type="textarea" :valeur="$d['itineraire'] ?? null" col="col-12" />
                <x-champ nom="total_lu" label="Total lu dans le document" type="number" :valeur="$d['total_lu'] ?? null" col="col-12" />
                <div class="col-12"><table class="table table-sm"><thead><tr><th>Produit</th><th>Transporté</th><th>Autorisé à l’importation</th></tr></thead><tbody>
                    @foreach ($produits as $p)<tr><td>{{ $p->libelle_court }}</td>
                        <td><input type="number" min="0" class="form-control form-control-sm" aria-label="Transporté" name="lignes[{{ $p->code }}]" value="{{ $d['lignes'][$p->code] ?? '' }}"></td>
                        <td><input type="number" min="0" class="form-control form-control-sm" aria-label="Autorisé" name="autorisees[{{ $p->code }}]" value="{{ $d['autorisees'][$p->code] ?? '' }}"></td></tr>@endforeach
                </tbody></table></div>
            @endif
            <x-champ nom="dossier_valide" label="Le dossier a-t-il été validé ?" type="select" col="col-12" :vide="false"
                :options="['' => 'Pas encore décidé (non compté)', '1' => 'Validé : compté dans les statistiques', '0' => 'Non validé : non compté']"
                :valeur="isset($d['dossier_valide']) ? (int) $d['dossier_valide'] : ''" />
            @if ($element->statut->value !== 'valide')
            <div class="col-12 d-flex flex-wrap gap-2">
                <button class="btn btn-outline-primary" type="submit">Enregistrer les corrections</button>
                <button class="btn btn-success" type="submit" formaction="{{ route('reprise.valider', $element) }}">Reprendre et suivant</button>
                <button class="btn btn-outline-success" type="submit" formaction="{{ route('reprise.valider', [$element, 'retenir' => 1]) }}">Retenir cette version</button>
                <button class="btn btn-outline-danger" type="button" data-action-url="{{ route('reprise.rejeter', $element) }}" data-motif="Motif du rejet">Rejeter</button>
                <button class="btn btn-outline-secondary" type="button" data-action-url="{{ route('reprise.doublon', $element) }}" data-confirmer="Marquer ce document comme doublon ?">Marquer doublon</button>
            </div>
            @endif
        </form>
    </div>
</div>
@endsection
