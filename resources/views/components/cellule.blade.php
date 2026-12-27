@props(['valeur'])
@if (is_array($valeur))
    @foreach ($valeur as $titre => $v)<div class="sous-texte">{{ $titre }} : {{ $v }}</div>@endforeach
@else
    {{ $valeur }}
@endif
