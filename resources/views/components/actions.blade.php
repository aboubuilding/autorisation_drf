{{-- Menu de la colonne Actions. Position « fixed » : il n'est pas coupé par le défilement du tableau. --}}
@if (trim($slot) !== '')
<div class="dropdown">
    <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">Actions</button>
    <ul class="dropdown-menu dropdown-menu-end text-start">{{ $slot }}</ul>
</div>
@else
<span class="text-muted">—</span>
@endif
