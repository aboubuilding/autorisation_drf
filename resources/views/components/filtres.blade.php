@props(['cible' => '#liste', 'export' => null])
<form {{ $attributes->class('drf-filtres row g-2 mb-3') }} method="GET" data-filtres="{{ $cible }}">
    {{ $slot }}
    <div class="col-auto d-flex gap-2 align-items-end">
        <button type="submit" class="btn btn-primary" title="Filtrer"><i class="fas fa-search"></i> <span class="libelle">Filtrer</span></button>
        <a class="btn btn-outline-secondary" href="{{ url()->current() }}" title="Réinitialiser"><i class="fas fa-rotate-left d-none"></i> <span class="libelle">Réinitialiser</span></a>
        @if ($export)<a class="btn btn-outline-success" href="{{ $export }}" data-export><i class="fas fa-file-excel"></i> Excel</a>@endif
    </div>
</form>
