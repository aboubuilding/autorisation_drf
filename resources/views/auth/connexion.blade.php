<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — DRF Gestion</title>
    <link rel="icon" href="{{ asset('images/brand/drf-icon.svg') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/drf-brand.css') }}">
    @include('layouts.police')
</head>
<body>
<div class="drf-login drf-login--deux-panneaux">
    <section class="drf-login__panneau">
        <div class="drf-login__institution">
            <img class="drf-login__armoiries" src="{{ asset('images/brand/armoiries-togo.png') }}" alt="Armoiries du Togo">
            <div>
                <span class="drf-login__republique">RÉPUBLIQUE TOGOLAISE</span>
                <span class="drf-login__devise">Travail – Liberté – Patrie</span>
                <span class="drf-login__ministere">Ministère de l’Environnement et des Ressources forestières</span>
            </div>
        </div>
        <div class="drf-login__presentation">
            <img src="{{ asset('images/brand/drf-icon.svg') }}" alt="" width="72" height="72">
            <h1 class="drf-login__marque"><strong>DRF</strong> Gestion</h1>
            <span class="drf-login__direction">Direction des Ressources Forestières</span>
            <p class="drf-login__texte">Émission, suivi des quotas et archivage des autorisations forestières.</p>
            <ul class="drf-login__modules">
                <li><i class="fas fa-truck"></i> Transports</li>
                <li><i class="fas fa-tree"></i> Coupe et dégagement</li>
                <li><i class="fas fa-folder-open"></i> Archives</li>
                <li><i class="fas fa-chart-column"></i> Statistiques</li>
            </ul>
        </div>
        <div class="drf-login__panneau-pied"><div class="drf-flag-rule"><span></span><span></span><span></span><span></span><span></span></div>Usage réservé aux agents habilités.</div>
    </section>
    <main class="drf-login__main">
        <div class="drf-login__card">
            <p class="drf-login__surtitre">Accès sécurisé</p>
            <h2 class="drf-login__titre-form">Connexion</h2>
            <p class="drf-login__intro">Saisissez vos identifiants.</p>
            @if ($errors->any())<div class="drf-alerte drf-alerte--erreur" role="alert"><i class="fas fa-circle-exclamation"></i> {{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('connexion') }}">
                @csrf
                <div class="drf-field">
                    <label for="email">Adresse e-mail</label>
                    <input class="drf-input @error('email') is-invalid @enderror" type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>
                <div class="drf-field">
                    <label for="password">Mot de passe</label>
                    <div class="drf-input-mdp">
                        <input class="drf-input" type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="drf-input-mdp__bouton" aria-label="Afficher le mot de passe"
                                onclick="const c=document.getElementById('password');c.type=c.type==='password'?'text':'password'"><i class="fas fa-eye"></i></button>
                    </div>
                </div>
                <div class="drf-login__options"><label class="drf-case"><input type="checkbox" name="souvenir" value="1"> Se souvenir de moi</label></div>
                <button type="submit" class="drf-btn drf-btn--primary drf-btn--block">Se connecter</button>
            </form>
            <p class="drf-login__note"><a class="drf-lien" href="{{ route('presentation') }}">Présentation de l’application</a></p>
            <p class="drf-login__note">Mot de passe oublié : adressez-vous à l’administrateur.</p>
        </div>
    </main>
</div>
</body>
</html>
