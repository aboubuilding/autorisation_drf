<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titre }} — DRF Gestion</title>
    <link rel="stylesheet" href="{{ asset('app/assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/drf-brand.css') }}">
    @include('layouts.police')
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 text-center p-3">
    <main>
        <p class="display-4 mb-1">{{ $code }}</p>
        <h1 class="h4">{{ $titre }}</h1>
        <p>{{ $message }}</p>
        <a class="btn btn-outline-secondary" href="{{ url('/') }}">Retour à l’accueil</a>
    </main>
</body>
</html>
