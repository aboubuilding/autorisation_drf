<div class="row g-2 mb-2 drf-repeteur-ligne" data-ligne>
    <div class="col-md-6"><select class="form-select" name="essences[{{ $i }}][essence_id]" aria-label="Essence">
        <option value="">— Essence —</option>
        @foreach ($essences as $id => $nom)<option value="{{ $id }}" @selected(($l['essence_id'] ?? null) == $id)>{{ $nom }}</option>@endforeach
    </select></div>
    <div class="col-md-2"><input class="form-control" type="number" min="0" name="essences[{{ $i }}][nb_pieds]" value="{{ $l['nb_pieds'] ?? '' }}" placeholder="Pieds" aria-label="Pieds"></div>
    <div class="col-md-3"><input class="form-control" type="number" min="0" step="0.001" name="essences[{{ $i }}][volume_m3]" value="{{ $l['volume_m3'] ?? '' }}" placeholder="Volume (m³)" aria-label="Volume"></div>
    <div class="col-md-1"><button type="button" class="btn btn-outline-danger" data-retirer-ligne aria-label="Retirer"><i class="fas fa-trash"></i></button></div>
</div>
