# Suivi des exigences

États : fait, partiel, à faire.

## Socle technique

| Exigence | Fichiers | État |
| --- | --- | --- |
| 31 tables applicatives, vues statistiques | `database/migrations` | fait |
| Rôles, matrice des droits, portée par type, menus selon le rôle | `config/droits.php`, `config/menu.php`, `app/Policies`, `app/Providers/AppServiceProvider.php` | fait |
| Contrôleurs → Form Requests → Services → Repositories → Models ; enums ; trait de cycle de vie | `app/` | fait |
| AJAX : listes, filtres, modales, assistants, réponses JSON | `public/js/app.js`, `public/js/assistant.js` | fait |
| Gabarit, composants Blade, charte, Manrope locale | `resources/views/layouts`, `resources/views/components`, `public/css` | fait |
| Interface en français, fuseau Africa/Lome | `lang/fr`, `config/app.php`, `resources/views/errors` | fait |
| Disque `archive` local ou Google Drive | `config/filesystems.php`, `app/Providers/AppServiceProvider.php` | partiel : mode API jamais essayé avec un compte réel |
| Moteur de documents Blade ou Word | `app/Services/Document` | partiel : Word et conversions non essayés (LibreOffice absent) |

## Menu 1. Tableau de bord

| Exigence | Fichiers | État |
| --- | --- | --- |
| Vue d’ensemble (compteurs, dépôt, quotas, dernières émissions, expirations, archivage, anomalies) | `AccueilController`, `StatistiqueService`, `views/accueil` | fait |

## Menu 2. Autorisations de transport

| Exigence | Fichiers | État |
| --- | --- | --- |
| Liste et recherche, export, duplication | `TransportController`, `DossierRepository`, `views/transports` | fait |
| Assistant en cinq étapes, cumuls, instantané du quota | `TransportService`, `QuotaService`, `TransportRequest` | fait |
| À vérifier et à valider | — | supprimé à la demande du maître d’ouvrage (voir plus bas) |
| Aperçu, impression, réimpression, papier pré-imprimé | `DocumentService`, `views/documents`, `config/preimpression.php` | partiel : mise en page à comparer aux originaux ; textes officiels à fournir |
| Annulations | `DossierController` | fait |

## Menu 3. Importations et quittances

| Exigence | Fichiers | État |
| --- | --- | --- |
| Importations, fiche, pièces jointes, modification motivée | `SourceController`, `SourceService`, `views/sources` | fait |
| Suivi des quotas, relevé, alertes | `QuotaController`, `QuotaService`, `views/quotas` | fait |
| Quittances et scan | `QuittanceController`, `QuittanceService` | fait |

## Menu 4. Documents et Drive

| Exigence | Fichiers | État |
| --- | --- | --- |
| Boîte de dépôt, rattachement, régularisation, rejet, doublon | `DepotService`, `DepotController`, `views/depot` | fait (régularisation : transports) |
| Archives : explorateur, empreinte, lien, relance | `ArchiveController`, `ArchiveService`, `views/archives` | fait (lien Drive en mode API seulement ; sinon chemin) |
| Rapprochement | `RapprochementService`, `RapprochementController` | fait |

## Menu 5. Reprise de l’historique

| Exigence | Fichiers | État |
| --- | --- | --- |
| Nouveau lot : inventaire, pilote, analyse en tâche de fond | `Reprise/RepriseService`, `Jobs/AnalyserLot` | fait (pilote : N premiers fichiers) |
| Lecture et extraction des documents Word | `Reprise/LecteurWord`, `Reprise/ExtracteurService` | partiel : essayé sur des documents fictifs ; `.doc` exige LibreOffice ; coupe partielle |
| Suivi des lots, annulation, export | `RepriseController`, `views/reprise` | fait |
| Vérification à deux volets | `views/reprise/element.blade.php` | fait (aperçu PDF avec LibreOffice, sinon texte surligné) |
| Rapport de migration, recalcul, clôture | `RepriseService::rapport` | fait |

## Menu 6. Statistiques

| Exigence | Fichiers | État |
| --- | --- | --- |
| Tableau de bord, comparaison, détail | `StatistiqueController`, `StatistiqueRepository`, `public/js/graphiques.js` | fait |
| Rapports détaillés, jeux de filtres, Excel et PDF | `StatistiqueService::rapport` | fait |
| Alertes de quota | `StatistiqueService::alertes` | fait |
| Registre, Excel, CSV, JSON, impression | `StatistiqueController` | fait |
| Consolidation multi-postes | `ConsolidationService` | fait |

## Menu 7. Référentiels

| Exigence | Fichiers | État |
| --- | --- | --- |
| Opérateurs (fusion), produits, itinéraires, types, signataires, destinataires, structures, essences | `Support/Referentiels.php`, `ReferentielController`, `ReferentielService` | fait |

## Menu 8. Administration

| Exigence | Fichiers | État |
| --- | --- | --- |
| Utilisateurs et rôles | `Support/Referentiels.php` | fait |
| Modèles de documents : versions, balises, essai, décalage | `AdministrationController`, `ModeleService` | fait |
| Paramètres et tests Drive | `AdministrationController` | fait |
| Journal d’audit et export | `AuditService`, `Auditable`, `views/administration` | fait |
| Sauvegardes et état du système | `SauvegardeService` | fait |

## Menu 9. Coupe et dégagement

| Exigence | Fichiers | État |
| --- | --- | --- |
| Liste, assistant en cinq étapes, références « Vu », renouvellements | `CoupeController`, `CoupeService`, `views/coupes` | partiel : pages 2 et suivantes des modèles non reçues |

## Règles de gestion

| Exigence | Fichiers | État |
| --- | --- | --- |
| RG01, RG02 numérotation transactionnelle | `NumerotationService`, `ConcurrenceTest` | fait |
| RG03 à RG06 rattachement, quota, cumuls, ordre | `QuotaService`, `TransportService`, `QuotaTest` | fait |
| RG07 à RG12 statuts, immutabilité, annulation, validité, impression, lettres | `DossierService`, `NombreEnLettres` | fait |
| RG13 archivage et file d’attente | `ArchiveService`, `routes/console.php` | fait |
| RG14, RG15 dépôt et régularisation | `DepotService`, `DocumentsTest` | fait |
| RG16 reprise | `RepriseService`, `RepriseTest` | fait |
| RG17 à RG20 statistiques, alertes, droits, audit | `StatistiqueRepository`, `QuotaService`, `DroitsTest`, `AuditService` | fait |
| RG21 à RG26 références, copies, renouvellement, lettres, bénéficiaire, classement | `CoupeService`, `LiaisonService`, `BalisesService` | fait |

## Livrables et qualité

| Exigence | Fichiers | État |
| --- | --- | --- |
| `migrate --seed` puis `serve`, compte de démonstration, README | `database/seeders`, `README.md` | fait |
| Tests automatisés | `tests/` | fait |
| Revue de l’affichage mobile et de l’accessibilité | — | à faire : libellés et structure posés, pas de revue sur appareil ni à l’aide d’un outil |
| Contrôle visuel des écrans | — | partiel : connexion, accueil, dépôt, assistant transport et statistiques essayés au navigateur |

## Demandes après la première version

| Demande | État |
| --- | --- |
| Menus réduits à sept, bandeau et pied de page compacts, police IBM Plex Sans | fait |
| Tableaux de six colonnes au plus, menu « Actions » | fait |
| Autorisation de planches et chevrons d’après le document en usage, PDF téléchargeable dès le brouillon | fait |
| « Déjà transporté avant l’application » sur les importations | fait |
| Page de présentation | fait |
| Reprise préremplie avec numéro et date proposés | fait ; essayée sur quelques actes de coupe |
| Saisie en masse | fait |
| Guides administrateur et agent | fait |
| Plus de circuit de validation ; « Dossier validé / Non validé » après impression, par document ou par lot repris ; directeur en consultation seule | fait, couvert par les tests |
| Lecture du dossier « DRF TRANSPORT » : relevé des anciennes autorisations de transport, rangement par année, statistiques | fait ; lecteur .doc intégré, couvert par `TransportsHistoriquesTest` |
| Surveillance des dossiers « DOSSIERS_COUPE » et « DRF TRANSPORT » : tout fichier Word ajouté est détecté (toutes les 15 min) ; fichiers modifiés repris la nuit | fait, couvert par `SurveillanceTest` |
| Organisation du dossier des autorisations en COUPES/<type>/<année> et TRANSPORTS/<type>/<année> ; rangement automatique des fichiers détectés | fait, couvert par `SurveillanceTest` |
| Guides administrateur, agent et directeur mis à jour le 26/12/2026 (sept menus, transports du Drive, importations et quotas, coupe citée en fenêtre, statistiques, invalidation, « Sans numéro ») ; captures refaites sur la base fictive `autorisation_drf_guide` ; téléchargement du guide du profil en PDF depuis le menu de l'utilisateur | fait, couvert par `GuidesTest` |
| Vue d’ensemble redessinée (27/12/2026) : bandeau d’accueil avec la date et le choix de la période, synthèse côte à côte des coupes et des transports avec les éléments à traiter, « À surveiller » remonté, détail par type avec la part de chaque type ; les types sans acte sur la période sont regroupés sur une ligne ; thème sombre | fait, couvert par `AccueilTest` ; essayé au navigateur sur ordinateur, pas sur téléphone |
| Page de présentation redessinée (27/12/2026) : bandeau en deux colonnes avec illustration décorative, fonctions mises à jour (tous les types de transport, Drive, importations et quotas, invalidation), parcours en frise, trois profils, appel final ; toujours aucune donnée de la base | fait ; essayée au navigateur sur ordinateur |
| Polices de l’interface (27/12/2026) : Kumbh Sans pour le texte, Playfair Display pour les titres, sur toutes les pages (application, connexion, présentation, erreurs) ; documents PDF officiels inchangés | fait ; essayé au navigateur sur ordinateur |
| Écran « Activité du jour » (28/12/2026) : coupes et transports signés ou ajoutés dans la journée, saisis ou lus dans le Drive, chiffres du jour (pieds, volume, en attente de décision, brouillons), choix d'un jour passé, rechargement toutes les cinq minutes ; bouton depuis la vue d'ensemble, le menu Tableau de bord reste un lien direct | fait, couvert par `ActiviteJourTest` ; essayé au navigateur sur ordinateur (clair et sombre) |
| Nouveaux dossiers du Drive (29/12/2026) : lecture de « DOSSIERS_COUPE » et « TRANSPORT 2014 - 2015 » (liste de dossiers en paramètre), ancien dossier DOCUMENTS2 disparu retiré avec ses actes ; copies rangées dans `TRANSPORTS/<sous-dossier du Drive>/<année>/`, une par année ; coupes de « TRANSPORT 2014 - 2015/AUTORISATION DE COUPE » surveillées | fait, couvert par `AutorisationsCiteesTest` et `TransportsHistoriquesTest` |
| Autorisations de coupe et d'importation citées par les transports : regroupement, quantités autorisée, transportée et restante, statut du quota, quittances ; rattachement aux actes de coupe (±30 jours, même bénéficiaire) ; colonne « Liée à » et filtres dans les listes ; transports liés dans le détail d'un acte de coupe ; importations reconstituées dans Importations et quotas ; statistiques des liens et des quotas | fait, couvert par `AutorisationsCiteesTest` |
