<div class="row g-2 mb-2 drf-repeteur-ligne ligne-ordonnable" data-ligne>
    <div class="col-auto"><i class="fas fa-grip-vertical" aria-hidden="true"></i></div>
    <div class="col-md-3"><select class="form-select" name="references[{{ $i }}][nature]" aria-label="Nature">
        <option value="">— Nature —</option>
        @foreach (\App\Enums\NatureReference::cases() as $n)@continue($n->value === 'decret')<option value="{{ $n->value }}" @selected(($ref['nature'] ?? '') === $n->value)>{{ $n->libelle() }}</option>@endforeach
    </select></div>
    <div class="col-md-2"><input class="form-control" name="references[{{ $i }}][numero]" value="{{ $ref['numero'] ?? '' }}" placeholder="Numéro" aria-label="Numéro"></div>
    <div class="col-md-2"><input class="form-control" data-date name="references[{{ $i }}][date_reference]" value="{{ $ref['date_reference'] ?? '' }}" placeholder="Date" aria-label="Date"></div>
    <div class="col-md-2"><select class="form-select" name="references[{{ $i }}][structure_emettrice_id]" aria-label="Structure émettrice">
        <option value="">— Structure —</option>
        @foreach ($structures as $id => $nom)<option value="{{ $id }}" @selected(($ref['structure_emettrice_id'] ?? null) == $id)>{{ $nom }}</option>@endforeach
    </select></div>
    <div class="col-md"><input class="form-control" name="references[{{ $i }}][avis]" value="{{ $ref['avis'] ?? '' }}" placeholder="Avis" aria-label="Avis"></div>
    <div class="col-auto"><button type="button" class="btn btn-outline-danger" data-retirer-ligne aria-label="Retirer"><i class="fas fa-trash"></i></button></div>
</div>
