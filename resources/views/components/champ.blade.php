@props(['nom', 'label' => null, 'type' => 'text', 'valeur' => null, 'options' => null, 'requis' => false,
    'col' => 'col-md-6', 'vide' => true, 'aide' => null, 'multiple' => false])
@php
    $id = 'c_'.trim(preg_replace('/\W+/', '_', $nom), '_').'_'.Str::random(4);
    $cle = trim(str_replace(['[', ']'], ['.', ''], $nom), '.');
    $v = old($cle, $valeur);
    if ($v instanceof \Carbon\CarbonInterface) { $v = $v->toDateString(); }
    if ($v instanceof \BackedEnum) { $v = $v->value; }
@endphp
<div class="{{ $col }} mb-3">
    @if ($type === 'checkbox')
        <div class="form-check mt-md-4">
            <input type="hidden" name="{{ $nom }}" value="0">
            <input {{ $attributes->class('form-check-input') }} type="checkbox" name="{{ $nom }}" id="{{ $id }}" value="1" @checked($v)>
            <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
        </div>
    @else
        @if ($label)<label class="form-label" for="{{ $id }}">{{ $label }} @if ($requis)<span class="drf-requis">*</span>@endif</label>@endif
        @if ($type === 'select')
            <select {{ $attributes->class('form-select select2') }} name="{{ $nom }}{{ $multiple ? '[]' : '' }}" id="{{ $id }}" @required($requis) @if ($multiple) multiple @endif>
                @if ($vide && ! $multiple)<option value=""></option>@endif
                @foreach ($options ?? [] as $k => $libelle)
                    <option value="{{ $k }}" @selected($multiple ? in_array($k, (array) $v) : (string) $v === (string) $k)>{{ $libelle }}</option>
                @endforeach
                {{ $slot }}
            </select>
        @elseif ($type === 'textarea')
            <textarea {{ $attributes->class('form-control') }} name="{{ $nom }}" id="{{ $id }}" rows="3" @required($requis)>{{ $v }}</textarea>
        @else
            <input {{ $attributes->class('form-control') }} type="{{ $type === 'date' ? 'text' : $type }}" name="{{ $nom }}" id="{{ $id }}"
                   value="{{ $type === 'password' ? '' : $v }}" @required($requis) @if ($type === 'date') data-date placeholder="jj/mm/aaaa" @endif>
        @endif
        @if ($aide)<div class="form-text">{{ $aide }}</div>@endif
    @endif
</div>
