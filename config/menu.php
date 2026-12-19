<?php

// Menus 1 à 9 du document. Entrée : [libellé, route, paramètres, capacité] ; « groupe » = troisième niveau.
return [
    ['Tableau de bord', 'fa-gauge-high', 'tableau-de-bord', [
        ['Vue d’ensemble', 'tableau-de-bord', [], 'consulter'],
    ]],
    ['Transports', 'fa-truck', 'transports.*', [
        ['Liste et recherche', 'transports.index', [], 'consulter'],
        ['Nouvelle autorisation', 'transports.create', [], 'brouillon.gerer'],
        ['À vérifier et à valider', 'validation.index', [], 'dossier.verifier'],
        ['Aperçu et impression', 'impressions.index', [], 'dossier.imprimer'],
        ['Annulations', 'annulations.index', [], 'consulter'],
    ]],
    ['Importations', 'fa-file-import', 'sources.*|quotas.*|quittances.*', [
        ['Autorisations d’importation', 'sources.index', [], 'consulter'],
        ['Nouvelle fiche d’importation', 'sources.create', [], 'sources.gerer'],
        ['Suivi des quotas', 'quotas.index', [], 'consulter'],
        ['Quittances', 'quittances.index', [], 'consulter'],
    ]],
    ['Documents', 'fa-folder-open', 'depot.*|archives.*|rapprochement.*', [
        ['Boîte de dépôt', 'depot.index', [], 'depot.traiter'],
        ['Archives', 'archives.index', [], 'consulter'],
        ['Rapprochement', 'rapprochement.index', [], 'rapprochement.consulter'],
    ]],
    ['Reprise', 'fa-clock-rotate-left', 'reprise.*', [
        ['Nouveau lot', 'reprise.create', [], 'reprise.lancer'],
        ['Suivi des lots', 'reprise.index', [], 'reprise.lancer'],
        ['Vérification des documents', 'reprise.verification', [], 'reprise.verifier'],
        ['Rapport de migration', 'reprise.rapport', [], 'reprise.rapport'],
    ]],
    ['Statistiques', 'fa-chart-column', 'statistiques.*', [
        ['Tableau de bord statistique', 'statistiques.tableau', [], 'stats.perimetre'],
        ['Rapports détaillés', 'statistiques.rapports', [], 'rapports.voir'],
        ['Alertes de quota', 'statistiques.alertes', [], 'alertes.voir'],
        ['Registre et exports', 'statistiques.registre', [], 'registre.voir'],
        ['Consolidation multi-postes', 'statistiques.consolidation', [], 'consolidation.gerer'],
    ]],
    ['Référentiels', 'fa-book', 'referentiels.*', [
        ['Opérateurs', 'referentiels.index', ['operateurs'], 'operateurs.gerer'],
        ['Produits', 'referentiels.index', ['produits'], 'referentiels.gerer'],
        ['Itinéraires', 'referentiels.index', ['itineraires'], 'operateurs.gerer'],
        ['Types d’autorisation', 'referentiels.index', ['types'], 'referentiels.gerer'],
        ['groupe' => 'Signataires et copies', 'entrees' => [
            ['Signataires', 'referentiels.index', ['signataires'], 'referentiels.gerer'],
            ['Destinataires de copie', 'referentiels.index', ['destinataires'], 'referentiels.gerer'],
        ]],
        ['Structures de suivi', 'referentiels.index', ['structures'], 'referentiels.gerer'],
        ['Essences', 'referentiels.index', ['essences'], 'referentiels.gerer'],
    ]],
    ['Administration', 'fa-gear', 'administration.*', [
        ['Utilisateurs et rôles', 'referentiels.index', ['utilisateurs'], 'admin.gerer'],
        ['Modèles de documents', 'administration.modeles', [], 'referentiels.gerer'],
        ['Paramètres', 'administration.parametres', [], 'admin.gerer'],
        ['Journal d’audit', 'administration.audit', [], 'audit.consulter'],
        ['Sauvegardes et état du système', 'administration.systeme', [], 'admin.gerer'],
    ]],
    ['Coupe et dégagement', 'fa-tree', 'coupes.*', [
        ['Liste et recherche', 'coupes.index', [], 'consulter'],
        ['Nouvelle autorisation', 'coupes.create', [], 'brouillon.gerer'],
        ['Renouvellements', 'coupes.renouvellements', [], 'consulter'],
    ]],
];
