<!DOCTYPE html>
<html lang="fr" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titre', 'DRF Gestion') — DRF Gestion</title>
    <link rel="icon" href="{{ asset('images/brand/drf-icon.svg') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/plugins/flatpickr/flatpickr.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/drf-brand.css') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/css/drf.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('drf.version') }}">
    @stack('styles')
</head>
<body>
<div class="env-page-wrapper">
    <header class="drf-bandeau drf-sur-vert">
        <div class="drf-bandeau__inst">
            <img class="drf-bandeau__armoiries" src="{{ asset('images/brand/armoiries-togo.png') }}" alt="Armoiries du Togo">
            <div class="drf-bandeau__textes">
                <span class="drf-bandeau__rep">RÉPUBLIQUE TOGOLAISE</span>
                <span class="drf-bandeau__min">Ministère de l’Environnement, des Ressources forestières, de la Protection côtière et du Changement climatique</span>
            </div>
        </div>
        <span class="drf-bandeau__min">Direction des Ressources Forestières — {{ config('drf.poste_code') }}</span>
    </header>

    @include('layouts.entete')

    <x-page-header :titre="$__env->yieldContent('titre')" :icone="$__env->yieldContent('icone', 'fa-leaf')">
        <x-slot:fil>@yield('fil')</x-slot:fil>
        @yield('actions')
    </x-page-header>

    <main class="env-content-area">
        @yield('contenu')
    </main>

    <footer class="env-footer">
        <div class="env-footer-band drf-flag-rule"><span></span><span></span><span></span><span></span><span></span></div>
        <div class="env-footer-body">
            <div class="env-footer-left">
                <img class="env-footer-logo" src="{{ asset('images/brand/drf-icon.svg') }}" alt="">
                <div class="env-footer-copy"><strong>DRF Gestion</strong><br><small>Autorisations forestières — {{ now()->year }}</small></div>
            </div>
            <div class="env-footer-right"><span class="env-footer-version">{{ config('drf.version') }}</span></div>
        </div>
    </footer>
</div>

<div class="env-toasts">
    @foreach (['succes' => 'success', 'erreur' => 'danger'] as $cle => $type)
        @if (session($cle))
            <div class="alert alert-{{ $type }} alert-dismissible fade show shadow env-toast" role="alert" @if ($type === 'success') data-auto-fermeture="6000" @endif>
                {{ session($cle) }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
            </div>
        @endif
    @endforeach
</div>

<script src="{{ asset('app/assets/js/jquery-3.7.1.min.js') }}"></script>
<script src="{{ asset('app/assets/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('app/assets/plugins/select2/js/select2.min.js') }}"></script>
<script src="{{ asset('app/assets/plugins/sweetalert/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('app/assets/plugins/flatpickr/flatpickr.js') }}"></script>
<script src="{{ asset('app/assets/js/drf.js') }}"></script>
<script src="{{ asset('js/app.js') }}?v={{ config('drf.version') }}"></script>
@stack('scripts')
</body>
</html>
