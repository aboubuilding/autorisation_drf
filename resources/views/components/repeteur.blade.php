@props(['nom', 'minimum' => 0, 'ajouter' => 'Ajouter une ligne', 'ordonnable' => false])
<div data-repeteur="{{ $nom }}" data-minimum="{{ $minimum }}">
    <template>{{ $modele }}</template>
    <div data-lignes @if ($ordonnable) data-ordonnable @endif>{{ $slot }}</div>
    <button type="button" class="btn btn-outline-primary btn-sm" data-ajouter-ligne><i class="fas fa-plus"></i> {{ $ajouter }}</button>
</div>
