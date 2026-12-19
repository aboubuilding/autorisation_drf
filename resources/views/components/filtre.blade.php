@props(['nom', 'label', 'type' => 'text', 'options' => null])
<div class="col-6 col-md-3 col-xl-2">
    <label class="form-label" for="f_{{ $nom }}">{{ $label }}</label>
    @if ($options !== null)
        <select class="form-select" name="{{ $nom }}" id="f_{{ $nom }}">
            <option value="">Tous</option>
            @foreach ($options as $k => $v)<option value="{{ $k }}" @selected((string) request($nom) === (string) $k)>{{ $v }}</option>@endforeach
        </select>
    @else
        <input class="form-control" type="{{ $type === 'date' ? 'text' : $type }}" name="{{ $nom }}" id="f_{{ $nom }}" value="{{ request($nom) }}" @if ($type === 'date') data-date placeholder="jj/mm/aaaa" @endif>
    @endif
</div>
