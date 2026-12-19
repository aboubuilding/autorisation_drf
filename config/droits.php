<?php

// Matrice des droits du document de conception (source unique, semée dans les permissions).
$tous = ['administrateur', 'directeur', 'chef_division', 'agent_saisie', 'agent_archives', 'consultant'];

return [
    'roles' => [
        'administrateur' => 'Administrateur',
        'directeur' => 'Directeur (signataire)',
        'chef_division' => 'Chef de division',
        'agent_saisie' => 'Agent de saisie',
        'agent_archives' => 'Agent d’archives',
        'consultant' => 'Consultant',
    ],
    'capacites' => [
        'consulter' => $tous,
        'brouillon.gerer' => ['chef_division', 'agent_saisie'],
        'dossier.verifier' => ['directeur', 'chef_division'],
        // Chef de division : paramétrable (paramètre « validation_chef »)
        'dossier.valider' => ['directeur', 'chef_division'],
        'dossier.imprimer' => ['directeur', 'chef_division', 'agent_saisie'],
        'dossier.annuler' => ['directeur'],
        'sources.gerer' => ['directeur', 'chef_division', 'agent_saisie'],
        'depot.traiter' => ['chef_division', 'agent_saisie', 'agent_archives'],
        'archives.relancer' => ['agent_archives', 'administrateur'],
        'reprise.lancer' => ['administrateur', 'agent_archives'],
        'reprise.verifier' => ['agent_archives', 'chef_division', 'administrateur'],
        'reprise.rapport' => ['administrateur', 'agent_archives', 'directeur'],
        'rapprochement.consulter' => ['administrateur', 'agent_archives', 'directeur'],
        'rapprochement.lancer' => ['administrateur', 'agent_archives'],
        'stats.perimetre' => $tous,
        'stats.tous' => ['administrateur', 'directeur'],
        'rapports.voir' => ['chef_division', 'directeur', 'administrateur', 'consultant'],
        'alertes.voir' => ['chef_division', 'directeur', 'agent_saisie'],
        'registre.voir' => ['chef_division', 'directeur', 'administrateur', 'agent_archives'],
        'consolidation.gerer' => ['administrateur', 'agent_archives'],
        'operateurs.gerer' => ['administrateur', 'chef_division', 'agent_saisie'],
        'referentiels.gerer' => ['administrateur'],
        'admin.gerer' => ['administrateur'],
        'audit.consulter' => ['administrateur', 'directeur'],
    ],
];
