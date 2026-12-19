@props(['titre' => null, 'icone' => null])
<section {{ $attributes->class('card drf-carte mb-3') }}>
    @if ($titre)
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="drf-carte-titre h6 mb-0">@if ($icone)<i class="fas {{ $icone }} me-2"></i>@endif{{ $titre }}</h2>
            {{ $actions ?? '' }}
        </div>
    @endif
    <div class="card-body">{{ $slot }}</div>
</section>
