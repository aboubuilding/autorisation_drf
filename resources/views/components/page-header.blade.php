@props(['titre' => '', 'icone' => 'fa-leaf'])
<div class="env-page-header">
    <div class="env-page-header-left">
        <h1 class="env-page-title-main"><span class="title-icon"><i class="fas {{ $icone }}"></i></span> {{ $titre }}</h1>
        <ol class="env-breadcrumb">
            <li><a href="{{ route('tableau-de-bord') }}">Accueil</a></li>
            @foreach (array_filter(array_map('trim', explode('|', (string) ($fil ?? '')))) as $etape)
                <li>{{ $etape }}</li>
            @endforeach
            <li>{{ $titre }}</li>
        </ol>
    </div>
    <div class="env-page-header-right d-flex flex-wrap gap-2">{{ $slot }}</div>
</div>
