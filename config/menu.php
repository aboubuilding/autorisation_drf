<?php

// Sept menus au plus (sept aujourd’hui). Un menu à une seule entrée s’affiche comme un lien direct (Tableau de bord). Menu : [libellé, icône, routes actives, entrées, famille]. Entrée : [libellé, route, paramètres,
// capacité] ; « groupe » = troisième niveau ; « types » = un groupe par type de document de la famille du menu
// (App\Support\Menu), y compris les types des actes de transport lus dans le Drive. Un menu de famille est actif sur toute page de cette famille (fiches, impression, annulations…).
return [
    ['Tableau de bord', 'fa-gauge-high', 'tableau-de-bord|jour', [
        ['Vue d’ensemble', 'tableau-de-bord', [], 'consulter'],
    ]],
    ['Autorisations de coupe', 'fa-tree', 'coupes.*', [
        'types',
        ['groupe' => 'Suivi des coupes', 'entrees' => [
            ['Ajoutées récemment', 'coupes.index', ['recents' => 1], 'consulter'],
            ['Tous les actes de coupe', 'coupes.index', [], 'consulter'],
            ['Renouvellements', 'coupes.renouvellements', [], 'consulter'],
            ['Quotas des coupes citées par les transports', 'citees.index', ['nature' => 'coupe', 'famille' => 'coupe'], 'consulter'],
            ['Saisie en masse', 'masse.create', ['famille' => 'coupe'], 'brouillon.gerer'],
            ['Aperçu et impression', 'impressions.index', ['famille' => 'coupe'], 'dossier.imprimer'],
            ['Annulations', 'annulations.index', ['famille' => 'coupe'], 'consulter'],
        ]],
    ], 'coupe'],
    ['Autorisations de transport', 'fa-truck', 'transports.*|transports-historiques.*', [
        'types',
        ['groupe' => 'Suivi des transports', 'entrees' => [
            ['Ajoutées récemment', 'transports.index', ['recents' => 1], 'consulter'],
            ['Toutes les autorisations de transport', 'transports.index', [], 'consulter'],
            ['Saisie en masse', 'masse.create', ['famille' => 'transport'], 'brouillon.gerer'],
            ['Aperçu et impression', 'impressions.index', ['famille' => 'transport'], 'dossier.imprimer'],
            ['Annulations', 'annulations.index', ['famille' => 'transport'], 'consulter'],
        ]],
    ], 'transport'],
    // Les autorisations d'importation alimentent les quotas que consomment les autorisations de transport
    ['Importations et quotas', 'fa-file-import', 'sources.*|quotas.*|quittances.*|citees.*', [
        ['groupe' => 'Autorisations d’importation', 'entrees' => [
            ['Nouvelle autorisation d’importation', 'sources.create', [], 'sources.gerer'],
            ['Toutes les autorisations d’importation', 'sources.index', [], 'consulter'],
            ['Ouvertes', 'sources.index', ['statut' => 'ouverte'], 'consulter'],
            ['Soldées', 'sources.index', ['statut' => 'soldee'], 'consulter'],
            ['Annulées', 'sources.index', ['statut' => 'annulee'], 'consulter'],
            ['Reconstituées depuis le Drive', 'citees.index', ['nature' => 'importation'], 'consulter'],
        ]],
        ['groupe' => 'Suivi des quotas', 'entrees' => [
            ['Situation des quotas par importation', 'quotas.index', [], 'consulter'],
            ['Importations sous le seuil d’alerte', 'quotas.index', ['alerte' => 1], 'consulter'],
            ['Quittances', 'quittances.index', [], 'consulter'],
        ]],
    ]],
    ['Statistiques', 'fa-chart-column', 'statistiques.*', [
        ['Tableau de bord statistique', 'statistiques.tableau', [], 'stats.perimetre'],
        // « Rapports détaillés » retiré du menu (26/12/2026) : seul le rapport par préfecture reste, depuis Référentiels → Préfectures
        ['Alertes de quota', 'statistiques.alertes', [], 'alertes.voir'],
    ]],
    ['Référentiels', 'fa-book', 'referentiels.index', [
        ['groupe' => 'Opérateurs et produits', 'entrees' => [
            ['Opérateurs', 'referentiels.index', ['operateurs'], 'operateurs.gerer'],
            ['Produits', 'referentiels.index', ['produits'], 'referentiels.gerer'],
            ['Essences', 'referentiels.index', ['essences'], 'referentiels.gerer'],
        ]],
        ['groupe' => 'Paramétrage des documents', 'entrees' => [
            ['Types d’autorisation', 'referentiels.index', ['types'], 'referentiels.gerer'],
            ['Itinéraires', 'referentiels.index', ['itineraires'], 'operateurs.gerer'],
        ]],
        ['groupe' => 'Territoire', 'entrees' => [
            ['Préfectures', 'referentiels.index', ['prefectures'], 'referentiels.gerer'],
            ['Structures de suivi (directions préfectorales)', 'referentiels.index', ['structures'], 'referentiels.gerer'],
        ]],
        ['groupe' => 'Signataires et copies', 'entrees' => [
            ['Signataires', 'referentiels.index', ['signataires'], 'referentiels.gerer'],
            ['Destinataires de copie', 'referentiels.index', ['destinataires'], 'referentiels.gerer'],
        ]],
    ]],
    ['Administration', 'fa-gear', 'administration.*|actes-drive.*|depot.*|archives.*|rapprochement.*|reprise.*', [
        ['groupe' => 'Application', 'entrees' => [
            ['Utilisateurs et rôles', 'referentiels.index', ['utilisateurs'], 'admin.gerer'],
            ['Modèles de documents', 'administration.modeles', [], 'referentiels.gerer'],
            ['Paramètres', 'administration.parametres', [], 'admin.gerer'],
            ['Journal d’audit', 'administration.audit', [], 'audit.consulter'],
            ['Sauvegardes et état du système', 'administration.systeme', [], 'admin.gerer'],
        ]],
        // Outils du Drive : les listes de coupes et de transports reflètent déjà le Drive
        ['groupe' => 'Drive et reprise', 'entrees' => [
            ['Fichiers du Drive', 'actes-drive.index', [], 'consulter'],
            ['Boîte de dépôt', 'depot.index', [], 'depot.traiter'],
            ['Archives', 'archives.index', [], 'consulter'],
            ['Rapprochement', 'rapprochement.index', [], 'rapprochement.consulter'],
            ['Reprise : nouveau lot', 'reprise.create', [], 'reprise.lancer'],
            ['Reprise : suivi des lots', 'reprise.index', [], 'reprise.lancer'],
            ['Reprise : vérification des documents', 'reprise.verification', [], 'reprise.verifier'],
            ['Reprise : rapport de migration', 'reprise.rapport', [], 'reprise.rapport'],
        ]],
    ]],
];
