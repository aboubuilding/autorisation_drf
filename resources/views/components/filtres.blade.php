@props(['cible' => '#liste', 'export' => null])
<form class="drf-filtres row g-2 mb-3" method="GET" data-filtres="{{ $cible }}">
    {{ $slot }}
    <div class="col-auto d-flex gap-2 align-items-end">
        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filtrer</button>
        <a class="btn btn-outline-secondary" href="{{ url()->current() }}">Réinitialiser</a>
        @if ($export)<a class="btn btn-outline-success" href="{{ $export }}" data-export><i class="fas fa-file-excel"></i> Excel</a>@endif
    </div>
</form>
