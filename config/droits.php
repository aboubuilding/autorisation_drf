<?php

// Trois profils (demande du maître d’ouvrage). Source unique, semée dans les permissions.
$tous = ['administrateur', 'directeur', 'agent_saisie'];
$gestion = ['administrateur', 'agent_saisie'];

return [
    'roles' => [
        'administrateur' => 'Administrateur',
        'directeur' => 'Directeur (consultation)',
        'agent_saisie' => 'Agent de saisie',
    ],
    'capacites' => [
        // Le directeur ne fait que consulter : aucune capacité d'écriture
        'consulter' => $tous,
        'brouillon.gerer' => $gestion,
        'dossier.imprimer' => $gestion,
        'dossier.decider' => $gestion,
        // Invalidation motivée et rétablissement d'un document (décision du 26/12/2026 : les trois profils)
        'document.invalider' => $tous,
        // Numéro d'un ancien document repris sans numéro (ou corrigé), saisi plus tard
        'dossier.numeroter' => $gestion,
        'dossier.annuler' => ['agent_saisie'],
        // Un dossier établi ne se supprime que par l'administrateur ; les quantités reviennent en stock
        'dossier.supprimer' => ['administrateur'],
        'sources.gerer' => $gestion,
        // Départs de véhicules : quantités effectivement transportées
        'depot.traiter' => $gestion,
        'archives.relancer' => $gestion,
        'reprise.lancer' => $gestion,
        'reprise.verifier' => $gestion,
        'reprise.rapport' => $tous,
        'rapprochement.consulter' => $tous,
        'rapprochement.lancer' => $gestion,
        'stats.perimetre' => $tous,
        'stats.tous' => ['administrateur', 'directeur'],
        'rapports.voir' => $tous,
        'alertes.voir' => $tous,
        'registre.voir' => $tous,
        'consolidation.gerer' => ['administrateur'],
        'operateurs.gerer' => $gestion,
        'referentiels.gerer' => ['administrateur'],
        'admin.gerer' => ['administrateur'],
        'audit.consulter' => ['administrateur', 'directeur'],
    ],
];
