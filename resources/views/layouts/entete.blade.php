@php $u = auth()->user(); @endphp
<div class="henv-root">
    <div class="henv-top">
        <a class="henv-brand" href="{{ route('tableau-de-bord') }}">
            <span class="drf-logo drf-logo--on-dark">
                <img src="{{ asset('images/brand/drf-logo-white.svg') }}" alt="DRF Gestion" height="34">
            </span>
        </a>
        <form class="henv-search-wrap" action="{{ url('transports') }}" role="search">
            <i class="fas fa-search henv-search-ico"></i>
            <input class="henv-search-input" type="search" name="numero" placeholder="Rechercher un numéro d’autorisation…" aria-label="Rechercher un numéro">
        </form>
        <div class="henv-top-right">
            <button type="button" class="henv-icon-btn" id="envThemeToggle" aria-label="Changer de thème"><i id="envThemeIcon" class="fas fa-moon"></i></button>
            <div class="henv-avatar-wrap" id="henv-avatar-wrap">
                <button type="button" class="henv-avatar-btn" id="henv-avatar-btn">
                    <span class="henv-avatar-circle">{{ Str::upper(Str::substr($u->name, 0, 2)) }}</span>
                    <div><div class="henv-avatar-name">{{ $u->name }}</div><div class="henv-avatar-role">{{ $u->roleLibelle() }}</div></div>
                    <i class="fas fa-chevron-down henv-avatar-caret"></i>
                </button>
                <div class="henv-user-drop">
                    <div class="henv-udrop-header">
                        <div class="henv-udrop-name">{{ $u->name }}</div>
                        <div class="henv-udrop-email">{{ $u->email }}</div>
                        <span class="henv-udrop-role">{{ $u->roleLibelle() }}</span>
                    </div>
                    <a class="henv-udrop-item" href="{{ route('compte') }}"><i class="fas fa-user-gear"></i> Mon compte</a>
                    <div class="henv-udrop-div"></div>
                    <form method="POST" action="{{ route('deconnexion') }}">@csrf
                        <button type="submit" class="henv-udrop-item danger w-100 border-0 bg-transparent text-start"><i class="fas fa-right-from-bracket"></i> Se déconnecter</button>
                    </form>
                </div>
            </div>
            <button type="button" class="henv-hamburger" id="henv-hamburger" aria-label="Menu" aria-expanded="false"><span></span><span></span><span></span></button>
        </div>
    </div>
    <nav class="henv-nav" id="henv-main-nav" aria-label="Navigation principale">
        <div class="henv-nav-items" id="henv-nav-items">
            @foreach (config('menu') as [$libelle, $icone, $motif, $entrees])
                @php
                    $visibles = collect($entrees)->map(function ($e) use ($u) {
                        if (isset($e['groupe'])) {
                            $e['entrees'] = array_values(array_filter($e['entrees'], fn ($s) => Route::has($s[1]) && $u->can($s[3])));

                            return $e['entrees'] ? $e : null;
                        }

                        return Route::has($e[1]) && $u->can($e[3]) ? $e : null;
                    })->filter();
                @endphp
                @continue($visibles->isEmpty())
                <div class="hnenv-item {{ request()->routeIs(...explode('|', $motif)) ? 'active' : '' }}">
                    <a href="#" class="hnenv-trigger" aria-expanded="false"><i class="fas {{ $icone }}"></i>&nbsp;{{ $libelle }}&nbsp;<i class="fas fa-chevron-down caret"></i></a>
                    <div class="hnenv-drop" role="menu">
                        @foreach ($visibles as $e)
                            @if (isset($e['groupe']))
                                <div class="hnenv-groupe">
                                    <a href="#" class="hnenv-drop-item hnenv-groupe-titre" aria-expanded="false">{{ $e['groupe'] }} <i class="fas fa-chevron-right hnenv-groupe-caret"></i></a>
                                    <div class="hnenv-sous-drop">
                                        @foreach ($e['entrees'] as $s)<a class="hnenv-drop-item" href="{{ route($s[1], $s[2]) }}">{{ $s[0] }}</a>@endforeach
                                    </div>
                                </div>
                            @else
                                <a class="hnenv-drop-item" href="{{ route($e[1], $e[2]) }}">{{ $e[0] }}</a>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </nav>
</div>
