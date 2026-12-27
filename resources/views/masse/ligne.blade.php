<div class="border rounded p-3 mb-2" data-ligne>
    <div class="row g-2">
        @if ($type->famille->value === 'coupe')
            <div class="col-md-2"><label class="form-label">Civilité</label><select class="form-select" name="lignes[{{ $i }}][civilite]"><option>Monsieur</option><option>Madame</option></select></div>
            @foreach ([['nom', 'Bénéficiaire', 'text', 4], ['telephone', 'Téléphone', 'text', 3], ['domicile', 'Domicile', 'text', 3], ['date_demande', 'Date de la demande', 'date', 3],
                ['nb_pieds', 'Pieds', 'number', 2], ['volume_m3', 'Volume (m³)', 'number', 2], ['superficie_ha', 'Superficie (ha)', 'number', 2], ['lieu_dit', 'Lieu-dit', 'text', 3],
                ['commune', 'Commune', 'text', 4], ['prefecture', 'Préfecture', 'text', 4], ['region', 'Région', 'text', 4]] as [$nom, $label, $genre, $taille])
                <div class="col-md-{{ $taille }}"><label class="form-label">{{ $label }}</label><input class="form-control" type="{{ $genre }}" @if ($genre === 'number') step="any" min="0" @endif name="lignes[{{ $i }}][{{ $nom }}]"></div>
            @endforeach
        @else
            <div class="col-md-4"><label class="form-label">N° de quittance</label><input class="form-control" name="lignes[{{ $i }}][quittance_numero]"></div>
            <div class="col-md-4"><label class="form-label">Date de la quittance</label><input class="form-control" type="date" name="lignes[{{ $i }}][quittance_date]"></div>
            <div class="col-md-4"><label class="form-label">Véhicule</label><input class="form-control" name="lignes[{{ $i }}][vehicule]"></div>
            @foreach ($produits as $p)
                <div class="col-6 col-md"><label class="form-label">{{ $p->libelle_court }}</label><input class="form-control" type="number" min="0" name="lignes[{{ $i }}][quantites][{{ $p->id }}]"></div>
            @endforeach
        @endif
    </div>
    <button type="button" class="btn btn-link btn-sm text-danger px-0" data-retirer-ligne><i class="fas fa-trash"></i> Retirer cette ligne</button>
</div>
