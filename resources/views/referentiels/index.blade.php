@extends('layouts.app')
@section('titre', $def['titre'])
@section('icone', $def['icone'])
@section('fil', $def['cle'] === 'utilisateurs' ? 'Administration' : 'Référentiels')
@section('actions')
    @if ($def['cle'] === 'prefectures')@can('rapports.voir')<a class="btn btn-outline-primary" href="{{ route('statistiques.rapports', ['rapport' => 'par_prefecture']) }}"><i class="fas fa-table"></i> Rapport par préfecture</a>@endcan @endif
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#saisie" data-action="{{ route('referentiels.store', $def['cle']) }}"
            data-titre="Nouveau" data-modal-valeurs="{{ json_encode(['actif' => true, 'validite_jours' => (int) \App\Models\Parametre::valeur('validite_jours_defaut', 7)]) }}"><i class="fas fa-plus"></i> Nouveau</button>
@endsection
@section('contenu')
    <x-filtres>
        <x-filtre nom="q" label="Recherche" />
        @foreach ($def['filtres'] as $nom => $f)<x-filtre :nom="$nom" :label="$f['label']" :options="$f['options']" />@endforeach
    </x-filtres>
    <x-carte>
        <div id="liste" data-liste>@include($fragment)</div>
    </x-carte>

    @if ($def['cle'] === 'produits')
        <x-carte titre="Ordre d’affichage (glisser-déposer)" icone="fa-arrow-down-short-wide">
            <div class="row">
                @foreach (['ordre_phrase' => 'Phrase d’ouverture', 'ordre_detail' => 'Détail des quantités'] as $colonne => $libelle)
                    <div class="col-md-6">
                        <h3 class="h6">{{ $libelle }}</h3>
                        <ul class="list-group" data-ordre="{{ $colonne }}">
                            @foreach (\App\Models\Produit::orderBy($colonne)->get() as $p)<li class="list-group-item ligne-ordonnable" data-id="{{ $p->id }}"><i class="fas fa-grip-vertical me-2"></i>{{ $p->libelle_court }}</li>@endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-carte>
    @endif

    <x-modale id="saisie" titre="Saisie" :action="route('referentiels.store', $def['cle'])">
        @foreach ($def['champs']() as $c)
            @php [$nom, $label] = $c; $type = $c[2] ?? 'text'; $options = $c[3] ?? null; $requis = $c[4] ?? false; @endphp
            @if ($type === 'multiple')
                <x-champ :nom="$nom" :label="$label" type="select" :options="$options" multiple col="col-12" />
            @elseif ($type === 'repeteur')
                <div class="col-12 mb-3" data-champ-repeteur="{{ $nom }}">
                    <label class="form-label">{{ $label }}</label>
                    <x-repeteur :nom="$nom" :ordonnable="true">
                        <x-slot:modele>
                            <div class="row g-2 mb-2 align-items-center ligne-ordonnable" data-ligne>
                                <div class="col-auto"><i class="fas fa-grip-vertical"></i></div>
                                @foreach ($options as $sc)
                                    <div class="col">
                                        @if (($sc[2] ?? null) === 'checkbox')
                                            <label class="form-check-label"><input type="checkbox" class="form-check-input" name="{{ $nom }}[__INDEX__][{{ $sc[0] }}]" value="1" data-sous="{{ $sc[0] }}"> {{ $sc[1] }}</label>
                                        @elseif (isset($sc[2]))
                                            <select class="form-select" name="{{ $nom }}[__INDEX__][{{ $sc[0] }}]" data-sous="{{ $sc[0] }}" aria-label="{{ $sc[1] }}">
                                                @foreach ($sc[2] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                            </select>
                                        @else
                                            <input class="form-control" name="{{ $nom }}[__INDEX__][{{ $sc[0] }}]" data-sous="{{ $sc[0] }}" placeholder="{{ $sc[1] }}">
                                        @endif
                                    </div>
                                @endforeach
                                <div class="col-auto"><button type="button" class="btn btn-outline-danger btn-sm" data-retirer-ligne aria-label="Retirer"><i class="fas fa-trash"></i></button></div>
                            </div>
                        </x-slot:modele>
                    </x-repeteur>
                </div>
            @elseif ($type === 'checkbox')
                <x-champ :nom="$nom" :label="$label" type="checkbox" />
            @elseif ($type === 'file')
                <x-champ :nom="$nom" :label="$label" type="file" col="col-12" />
            @else
                <x-champ :nom="$nom" :label="$label" :type="$type" :options="$options" :requis="$requis" :col="$type === 'textarea' ? 'col-12' : 'col-md-6'" />
            @endif
        @endforeach
    </x-modale>
@endsection
@push('scripts')
<script src="{{ asset('app/assets/plugins/sortablejs/Sortable.min.js') }}"></script>
<script>
$(function () {
    $('[data-ordonnable]').each(function () {
        const $rep = $(this).closest('[data-repeteur]');
        Sortable.create(this, { animation: 150, handle: '.fa-grip-vertical', onEnd: () => {
            $rep.find('[data-ligne]').each(function (i) { $(this).find('[name]').each(function () { this.name = this.name.replace(/\[\d+\]/, '[' + i + ']'); }); });
        } });
    });
    $('[data-ordre]').each(function () {
        const liste = this;
        Sortable.create(liste, { animation: 150, onEnd: () => {
            $.post(@json(route('referentiels.reordonner')), { colonne: $(liste).data('ordre'), ids: $(liste).children().map((_, li) => $(li).data('id')).get() })
                .done((r) => { DRF.toast(r.message, 'success'); APP.recharger(); }).fail(APP.erreur);
        } });
    });
    // Lignes répétables : remplies à l'ouverture de la modale de modification
    $('#saisie').on('shown.bs.modal', function (e) {
        const valeurs = $(e.relatedTarget).data('modal-valeurs') || {};
        $(this).find('[data-champ-repeteur]').each(function () {
            const nom = $(this).data('champ-repeteur');
            const $zone = $(this).find('[data-lignes]').empty();
            (valeurs[nom] || []).forEach((ligne) => {
                $(this).find('[data-ajouter-ligne]').trigger('click');
                const $l = $zone.find('[data-ligne]').last().stop(true, true).show();
                $l.find('[data-sous]').each(function () {
                    const v = ligne[$(this).data('sous')];
                    if (this.type === 'checkbox') this.checked = !!v; else this.value = v ?? '';
                });
            });
        });
    });
});
</script>
@endpush
