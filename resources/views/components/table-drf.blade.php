@props(['actions' => true, 'vide' => 'Aucun élément à afficher.', 'lignes' => null])
<div class="table-responsive">
    <table {{ $attributes->class(['table table-hover table-drf align-middle', 'avec-actions' => $actions]) }}>
        <thead><tr>{{ $entetes }}</tr></thead>
        <tbody>
            {{ $slot }}
            @if ($lignes !== null && count($lignes) === 0)
                <tr><td colspan="20" class="drf-vide text-center"><i class="fas fa-inbox"></i> {{ $vide }}</td></tr>
            @endif
        </tbody>
    </table>
</div>
@if ($lignes instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="form-text">{{ $lignes->total() }} élément(s)</span>
        {{ $lignes->onEachSide(1)->links() }}
    </div>
@endif
