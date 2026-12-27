<div class="row g-2 mb-2 drf-repeteur-ligne" data-ligne>
    <div class="col-md-5">
        <select class="form-select" name="lignes[{{ $i }}][produit_id]" aria-label="Produit" required>
            <option value="">— Produit —</option>
            @foreach ($produits as $id => $nom)<option value="{{ $id }}" @selected(($l['produit_id'] ?? null) == $id)>{{ $nom }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-3"><input class="form-control" type="number" min="1" step="1" name="lignes[{{ $i }}][quantite_autorisee]" value="{{ $l['quantite_autorisee'] ?? '' }}" placeholder="Quantité autorisée" aria-label="Quantité autorisée" required></div>
    <div class="col-md-3"><input class="form-control" type="number" min="0" step="1" name="lignes[{{ $i }}][quantite_anterieure]" value="{{ ($l['quantite_anterieure'] ?? 0) ?: '' }}" placeholder="Déjà transporté avant" title="Quantité transportée avant la mise en service de l’application" aria-label="Déjà transporté avant l’application"></div>
    <div class="col-md-1"><button type="button" class="btn btn-outline-danger" data-retirer-ligne aria-label="Retirer"><i class="fas fa-trash"></i></button></div>
</div>
