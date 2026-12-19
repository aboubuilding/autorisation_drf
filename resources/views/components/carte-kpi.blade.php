@props(['libelle', 'valeur', 'icone' => 'fa-chart-simple', 'detail' => null, 'href' => null])
<div {{ $attributes->class('drf-indicateur h-100') }}>
    <div class="drf-indicateur-icone"><i class="fas {{ $icone }}"></i></div>
    <div>
        <div class="drf-indicateur-libelle">{{ $libelle }}</div>
        <div class="drf-indicateur-valeur">@if ($href)<a href="{{ $href }}" class="text-reset text-decoration-none">{{ $valeur }}</a>@else{{ $valeur }}@endif</div>
        @if ($detail)<div class="drf-indicateur-detail">{{ $detail }}</div>@endif
    </div>
</div>
