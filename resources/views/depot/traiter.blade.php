@extends('layouts.app')
@section('titre', 'Traiter '.$doc->nom_fichier)
@section('icone', 'fa-inbox')
@section('fil', 'Documents et Drive | Boîte de dépôt')
@section('contenu')
<div class="deux-volets">
    <div>
        @if (in_array($doc->extension, ['jpg', 'jpeg', 'png']))<img class="img-fluid" src="{{ route('depot.apercu', $doc) }}" alt="Document déposé">
        @else<iframe class="apercu" title="Document déposé" src="{{ route('depot.apercu', $doc) }}"></iframe>@endif
    </div>
    <div>
        @if ($doc->statut->value === 'doublon')<div class="alert alert-warning">Un fichier identique existe déjà.</div>@endif
        <x-carte titre="Rattacher comme pièce jointe" icone="fa-paperclip">
            <form method="POST" action="{{ route('depot.joindre', $doc) }}" data-ajax novalidate>
                @csrf
                <div id="choix-cible"><x-champ nom="cible" label="Rattacher à" type="select" :options="['source' => 'Une importation', 'transport' => 'Un transport']" valeur="source" :vide="false" col="col-12" /></div>
                <div data-afficher-si="#choix-cible select=source"><x-champ nom="source_id" label="Importation" type="select" :options="$sources->pluck('reference', 'id')->all()" col="col-12" /></div>
                <div data-afficher-si="#choix-cible select=transport"><x-champ nom="transport_id" label="Transport" type="select" :options="$transports" col="col-12" /></div>
                <button class="btn btn-primary" type="submit">Rattacher</button>
            </form>
        </x-carte>
        <x-carte titre="Régulariser une autorisation déjà numérotée" icone="fa-pen-to-square">
            <form method="POST" action="{{ route('depot.regulariser', $doc) }}" data-ajax data-confirmer="Enregistrer cette autorisation régularisée ?" id="regul" novalidate>
                @csrf
                <div class="row">
                    <div class="col-12 mb-3"><label class="form-label" for="imp">Importation (détermine le type et l’opérateur)</label>
                        <select class="form-select" name="autorisation_importation_id" id="imp" required><option value="">— Choisir —</option>
                            @foreach ($sources as $s)<option value="{{ $s->id }}">{{ $s->operateur->raison_sociale }} — {{ $s->reference }}</option>@endforeach
                        </select></div>
                    <x-champ nom="numero" label="Numéro (séquence)" type="number" requis />
                    <x-champ nom="date_signature" label="Date de signature" type="date" requis />
                    <div class="col-md-6 mb-3"><label class="form-label" for="qex">Quittance existante</label><select class="form-select" name="quittance_id" id="qex"><option value="">— Nouvelle —</option></select></div>
                    <x-champ nom="quittance_numero" label="ou nouveau numéro" />
                    <x-champ nom="quittance_date" label="Date de la quittance" type="date" />
                    <x-champ nom="itineraire_texte" label="Itinéraire" type="textarea" col="col-12" />
                </div>
                <div id="regul-lignes"></div>
                <button class="btn btn-success" type="submit">Valider la régularisation</button>
            </form>
        </x-carte>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-danger" data-action-url="{{ route('depot.rejeter', $doc) }}" data-motif="Motif du rejet">Rejeter</button>
            <button class="btn btn-outline-secondary" data-action-url="{{ route('depot.doublon', $doc) }}" data-confirmer="Marquer doublon ?">Marquer doublon</button>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
$(function () {
    $('#imp').on('change', function () {
        $('#regul-lignes').empty();
        $('#qex option:not(:first)').remove();
        if (!this.value) return;
        $.get(@json(route('transports.source', '__ID__')).replace('__ID__', this.value)).done((r) => {
            r.data.quittances.forEach((q) => $('#qex').append(new Option(q.libelle, q.id)));
            r.data.lignes.forEach((l) => {
                const $d = $('<div class="mb-2"></div>');
                $('<label class="form-label"></label>').text(l.produit + ' (restant ' + l.restant + ')').appendTo($d);
                $('<input type="number" min="0" class="form-control">').attr('name', 'quantites[' + l.id + ']').appendTo($d);
                $('#regul-lignes').append($d);
            });
        }).fail(APP.erreur);
    });
});
</script>
@endpush
