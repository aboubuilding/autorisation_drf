@props(['cle'])
@php $actif = request('tri') === $cle; $sens = $actif && request('sens') !== 'desc' ? 'desc' : 'asc'; @endphp
<a href="{{ request()->fullUrlWithQuery(['tri' => $cle, 'sens' => $sens, 'page' => null]) }}" data-tri>{{ $slot }}
    <i class="fas fa-{{ $actif ? (request('sens') === 'desc' ? 'sort-down' : 'sort-up') : 'sort' }} small"></i></a>
