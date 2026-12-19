<ol class="drf-etapes" id="etapes">
    @foreach ($etapes as $i => $e)<li data-aller="{{ $i + 1 }}" role="button">{{ $e }}</li>@endforeach
</ol>
