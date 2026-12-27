@props(['nom', 'label', 'type' => 'text', 'options' => null, 'url' => null, 'choisi' => null])
<div class="col-6 col-md-3 col-xl-2">
    <label class="form-label" for="f_{{ $nom }}">{{ $label }}</label>
    @if ($url)
        {{-- Recherche dans la base au fil de la saisie (trop de valeurs pour une liste complète) --}}
        <select class="form-select" name="{{ $nom }}" id="f_{{ $nom }}" data-recherche="{{ $url }}" data-placeholder="Tous">
            <option value="">Tous</option>
            @if (filled(request($nom)))<option value="{{ request($nom) }}" selected>{{ $choisi ?? request($nom) }}</option>@endif
        </select>
    @elseif ($options !== null)
        <select class="form-select" name="{{ $nom }}" id="f_{{ $nom }}">
            <option value="">Tous</option>
            @foreach ($options as $k => $v)<option value="{{ $k }}" @selected((string) request($nom) === (string) $k)>{{ $v }}</option>@endforeach
        </select>
    @else
        <input class="form-control" type="{{ $type === 'date' ? 'text' : $type }}" name="{{ $nom }}" id="f_{{ $nom }}" value="{{ request($nom) }}" @if ($type === 'date') data-date placeholder="jj/mm/aaaa" @endif>
    @endif
</div>
