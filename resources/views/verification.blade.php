<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Vérification d’une autorisation</title>
<link rel="stylesheet" href="{{ asset('css/drf-brand.css') }}">    @include('layouts.police')
</head>
<body>
<div class="drf-login"><header class="drf-bandeau"><div class="drf-bandeau__inst"><img class="drf-bandeau__armoiries" src="{{ asset('images/brand/armoiries-togo.png') }}" alt="">
<div class="drf-bandeau__textes"><span class="drf-bandeau__rep">RÉPUBLIQUE TOGOLAISE</span><span class="drf-bandeau__min">Direction des Ressources Forestières</span></div></div></header>
<main class="drf-login__main"><div class="drf-login__card">
    <h1 class="drf-login__titre-form">{{ $d->libelle_numero }}</h1>
    <p>{{ $d->type->libelle }}</p>
    @if ($d->statut->value === 'annule')<div class="drf-alerte drf-alerte--erreur">Autorisation ANNULÉE.</div>
    @elseif ($d->estExpire())<div class="drf-alerte drf-alerte--erreur">Autorisation expirée depuis le @date($d->date_expiration).</div>
    @else<div class="drf-alerte drf-alerte--succes">Autorisation enregistrée et valide.</div>@endif
    <p>Signée le @date($d->date_signature)@if ($d->date_expiration), expire le @date($d->date_expiration)@endif.<br>
    Bénéficiaire : {{ $d->beneficiairePrincipal()?->raison_sociale }}</p>
</div></main></div>
</body></html>
