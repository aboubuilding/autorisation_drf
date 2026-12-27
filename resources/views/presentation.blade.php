<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DRF Gestion — Présentation</title>
    <link rel="icon" href="{{ asset('images/brand/drf-icon.svg') }}">
    <link rel="stylesheet" href="{{ asset('app/assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/drf-brand.css') }}">
    <link rel="stylesheet" href="{{ asset('css/presentation.css') }}?v={{ filemtime(public_path('css/presentation.css')) }}">
    @include('layouts.police')
</head>
{{-- Page publique : aucun contenu issu de la base --}}
<body class="pres">
<header class="pres-entete">
    <div class="pres-cadre pres-entete__ligne">
        <div class="pres-institution">
            <img src="{{ asset('images/brand/armoiries-togo.png') }}" alt="Armoiries du Togo">
            <div><strong>RÉPUBLIQUE TOGOLAISE</strong><span>{{ config('drf.ministere_court') }}</span></div>
        </div>
        <nav class="pres-nav" aria-label="Sections">
            <a href="#fonctions">Fonctions</a><a href="#parcours">Parcours</a><a href="#profils">Profils</a>
        </nav>
        <a class="pres-bouton" href="{{ route('connexion') }}"><i class="fas fa-right-to-bracket"></i> Se connecter</a>
    </div>
</header>

<main>
    <section class="pres-hero">
        <div class="pres-cadre pres-hero__grille">
            <div class="pres-hero__texte">
                <p class="pres-surtitre"><i class="fas fa-leaf"></i> Direction des Ressources Forestières</p>
                <h1>DRF Gestion</h1>
                <p class="pres-accroche">Établir les autorisations de coupe et de transport, suivre les quotas d’importation et retrouver chaque acte, saisi ou repris du Drive, au même endroit.</p>
                <div class="pres-hero__actions">
                    <a class="pres-bouton pres-bouton--jaune" href="{{ route('connexion') }}">Accéder à l’application <i class="fas fa-arrow-right"></i></a>
                    <a class="pres-bouton pres-bouton--contour" href="#fonctions">Découvrir les fonctions</a>
                </div>
                <ul class="pres-garanties">
                    <li><i class="fas fa-lock"></i> Accès réservé aux agents habilités</li>
                    <li><i class="fas fa-shield-halved"></i> Originaux du Drive jamais modifiés</li>
                    <li><i class="fas fa-clock-rotate-left"></i> Chaque opération tracée</li>
                </ul>
            </div>
            {{-- Illustration décorative (aucune donnée) --}}
            <div class="pres-illustration" aria-hidden="true">
                <div class="pres-doc">
                    <div class="pres-doc__entete"><span class="pres-doc__sceau"><i class="fas fa-tree"></i></span><div><b></b><i></i></div></div>
                    <div class="pres-doc__titre"></div>
                    <div class="pres-doc__ligne"></div><div class="pres-doc__ligne"></div><div class="pres-doc__ligne pres-doc__ligne--courte"></div>
                    <div class="pres-doc__tableau"><span></span><span></span><span></span><span></span><span></span><span></span></div>
                    <div class="pres-doc__pied"><span class="pres-doc__tampon">VALIDÉ</span><div class="pres-doc__signature"></div></div>
                </div>
                <div class="pres-bulle pres-bulle--quota"><i class="fas fa-gauge"></i><div><small>Quota restant</small><div class="pres-jauge"><span></span></div></div></div>
                <div class="pres-bulle pres-bulle--drive"><i class="fas fa-folder-open"></i><small>Lu dans le Drive</small></div>
            </div>
        </div>
        <div class="pres-drapeau"><span></span><span></span><span></span><span></span><span></span></div>
    </section>

    <section class="pres-cadre pres-section" id="fonctions">
        <p class="pres-section__surtitre">Fonctions</p>
        <h2>Ce que fait l’application</h2>
        <div class="pres-grille">
            @foreach ([
                ['truck', 'vert', 'Autorisations de transport', 'Tous les types de produits : saisie guidée en cinq étapes, à partir d’une autorisation d’importation ouverte. Les actes du dossier DRF TRANSPORT sont lus et listés avec les autres.'],
                ['tree', 'orange', 'Coupe et dégagement', 'Coupes d’éclaircie, rases, sélectives, dégagements et renouvellements, avec leurs références « Vu » et leur aperçu.'],
                ['file-import', 'bleu', 'Importations et quotas', 'Quantité autorisée, transportée et restante, produit par produit, avec relevés Excel et PDF et alertes d’épuisement.'],
                ['check-double', 'vert', 'Décision et invalidation', 'Après impression, l’agent indique si le dossier a été validé. Un document peut être invalidé avec un motif, puis rétabli.'],
                ['folder-open', 'jaune', 'Drive et archives', 'Chaque autorisation établie est archivée ; les fichiers ajoutés au Drive sont détectés, lus et rangés par type et par année.'],
                ['chart-column', 'bleu', 'Statistiques', 'Tableau de bord par période, comparaison avec la période précédente, détail par type, région et préfecture, exports.'],
            ] as [$icone, $teinte, $titre, $texte])
                <article class="pres-carte"><span class="pres-carte__icone pres-teinte--{{ $teinte }}"><i class="fas fa-{{ $icone }}"></i></span><h3>{{ $titre }}</h3><p>{{ $texte }}</p></article>
            @endforeach
        </div>
    </section>

    <section class="pres-section pres-section--fond" id="parcours">
        <div class="pres-cadre">
            <p class="pres-section__surtitre">Parcours</p>
            <h2>Le parcours d’une autorisation</h2>
            <ol class="pres-etapes">
                <li><i class="fas fa-pen-to-square"></i><strong>Saisir</strong><span>L’agent remplit les informations obligatoires ; le texte du document est rédigé automatiquement.</span></li>
                <li><i class="fas fa-stamp"></i><strong>Établir</strong><span>Numéro, date et code de vérification sont posés ; le document est archivé.</span></li>
                <li><i class="fas fa-print"></i><strong>Imprimer</strong><span>Le document est imprimé ou téléchargé en PDF.</span></li>
                <li><i class="fas fa-circle-check"></i><strong>Indiquer la suite</strong><span>« Dossier validé » ou « Non validé » : les statistiques ne comptent que les validés.</span></li>
            </ol>
        </div>
    </section>

    <section class="pres-cadre pres-section" id="profils">
        <p class="pres-section__surtitre">Profils</p>
        <h2>Trois profils, chacun son rôle</h2>
        <div class="pres-profils">
            <article><span class="pres-carte__icone pres-teinte--vert"><i class="fas fa-keyboard"></i></span><h3>Agent de saisie</h3><p>Saisit, établit et imprime les autorisations, indique la décision, traite la boîte de dépôt et reprend les anciens documents.</p></article>
            <article><span class="pres-carte__icone pres-teinte--bleu"><i class="fas fa-user-tie"></i></span><h3>Directeur</h3><p>Consulte les dossiers, les quotas, les statistiques et le journal d’audit.</p></article>
            <article><span class="pres-carte__icone pres-teinte--orange"><i class="fas fa-gear"></i></span><h3>Administrateur</h3><p>Configure les comptes, les listes de référence, les modèles de documents, le Drive et les sauvegardes.</p></article>
        </div>
        <p class="pres-note"><i class="fas fa-file-pdf"></i> Après connexion, chaque profil télécharge son guide d’utilisation en PDF depuis le menu sous son nom.</p>
    </section>

    <section class="pres-appel">
        <div class="pres-cadre pres-appel__ligne">
            <div><h2>Prêt à commencer ?</h2><p>Vos identifiants vous sont remis par l’administrateur de l’application.</p></div>
            <a class="pres-bouton pres-bouton--jaune" href="{{ route('connexion') }}"><i class="fas fa-right-to-bracket"></i> Se connecter</a>
        </div>
    </section>
</main>

<footer class="pres-pied">
    <div class="pres-cadre pres-pied__ligne">
        <span><img src="{{ asset('images/brand/drf-icon.svg') }}" alt=""> <strong>DRF Gestion</strong> — {{ config('drf.ministere_court') }}</span>
        <span>Usage réservé aux agents habilités</span>
    </div>
</footer>
</body>
</html>
