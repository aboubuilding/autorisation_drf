# Audit de l'existant au regard du second cahier des charges (« prompt maître »)

Date : 26/12/2026. Objet : situer chaque exigence du second cahier par rapport à l'application livrée (phases 0 à 9 et compléments), relever les contradictions avec les choix déjà faits, et fixer l'ordre des travaux.

## 1. Ce que l'application fait déjà

| Exigence du cahier | Existant | Écart |
|---|---|---|
| §2 Laravel, Blade, jQuery/AJAX, MySQL, Bootstrap 5, SweetAlert, Toastr | Laravel 13, Blade, jQuery/AJAX (`public/js/app.js`), MySQL, Bootstrap 5, SweetAlert et Toastr (thème `public/app/assets`) | Aucun |
| §2 Chart.js, DataTables | Graphiques ApexCharts ; tableaux AJAX maison (6 colonnes, actions en liste déroulante) | Pas de remplacement : il casserait l'existant sans gain fonctionnel |
| §2 Services, Repositories, FormRequests, Jobs, Policies | Services (25), Repositories (4), FormRequests, Jobs, Policies, permissions spatie | Pas d'interfaces `App\Repositories\Interfaces` |
| §3 Chemins Drive paramétrables | Administration → Paramètres → Drive : racine des archives, DOSSIERS_COUPE, DRF TRANSPORT | Pas d'écran « tester les chemins » distinct (contrôle à l'enregistrement) |
| §3.2 AUTORISATIONS/COUPES et TRANSPORTS par type et année | `COUPES/<type>/<année>`, `TRANSPORTS/<type ou origine>/<année>` (24/12/2026) | Types découverts dans les titres des documents, pas dans les noms de dossiers |
| §3.3 Surveillance, SHA-256, rien de modifié à la source, nouvelle version si modifié | `drf:surveiller` toutes les 15 min, passage complet la nuit, `fichiers_surveilles`, verrous, fichier illisible repris au passage suivant | Pas de bouton « synchroniser maintenant » pour DOSSIERS_COUPE ; journal par fichier mais pas de table `synchronisations` par passage |
| §4 Menus | 7 menus avec sous-menus par type d'acte | Sous-menus des documents par type et année à ajouter |
| §5 VALIDE / INVALIDÉ, motif, rétablissement | Décision « validé / non validé » (`dossier_valide`), retour arrière réservé à l'administrateur | Pas de motif ni d'historique d'invalidation dédié |
| §5.1 Numéro absent, saisi plus tard | Brouillons sans numéro ; reprise : numéro proposé | **Contradiction** (voir §3) |
| §6 Formulaires coupe et transport, champs variables seulement | Saisie unitaire et en masse, gabarits par type, références « Vu », liaisons | Gestion configurable des champs par type : partielle |
| §7 Quotas | Autorisations d'importation (`autorisations_source`, `lignes_source`) ; « déjà transporté » calculé, dépassement refusé en transaction avec verrou | Les **départs de véhicules** n'existent pas : « déjà transporté » = déjà autorisé. **Décision : l'application ne suit pas les départs** (voir HYPOTHESES) |
| §8 Directions préfectorales | `structures_suivi` (directions régionales, préfectorales, secteurs ODEF), rattachées aux transports | Rattachement des coupes, fiche et statistiques par direction : à faire |
| §9 Essences | `essences` (nom commun, scientifique), produits par essence | Code, catégorie, unité, statut : à compléter |
| §10 Signataires | `signataires` (dates de fonction, actif, signature numérisée) ; signataire figé dans l'acte | Signataire par défaut par famille d'acte : à vérifier ou compléter |
| §11 Modèles DOCX/PDF, copie définitive | Modèles administrables, balises, DOCX et PDF, JSON figé, archive horodatée | Conforme |
| §12 Tableau de bord et statistiques | Tableau de bord, statistiques par jour, semaine, mois et année, filtres, exports Excel et PDF | Graphes par direction préfectorale à ajouter (pas de quantités effectivement transportées : pas de départs) |
| §13 Recherche multicritère | Recherche dans les listes, registre | Recherche globale dans l'en-tête : à ajouter |
| §14 Trois profils | administrateur, directeur (consultation), agent de saisie | « Responsable » = l'actuel directeur ; droit d'invalider : **à trancher** |
| §16 Traçabilité | `journal_audit` (avant/après, utilisateur, date) | Conforme ; motif à ajouter pour l'invalidation |
| §19 Scénario B (agent local et API) | Mode multi-postes avec consolidation, hors ligne | Agent de synchronisation et API sécurisée : **à trancher** |
| §20 Tests | 92 tests fonctionnels | Tests des nouveaux points à écrire |

## 2. Risques liés à Google Drive Desktop

- Fichiers « en ligne seulement » : leur lecture déclenche un téléchargement. Elle est lente : environ 0,75 s par fichier, et plus de 10 min pour relever la taille et la date de 27 000 fichiers. C'est pourquoi le passage rapide ne contrôle que les nouveaux chemins et le passage complet n'a lieu que la nuit.
- Fichier en cours de synchronisation : il est illisible ou tronqué. Il est ignoré, puis repris au passage suivant ; le SHA-256 évite les doublons.
- Drive déconnecté : la racine est absente. Le passage s'arrête sans rien marquer.
- Processus PHP : il doit tourner sous le compte Windows qui voit `H:\Mon Drive`. Un service Windows lancé sous un autre compte ne voit pas le lecteur.
- Serveur distant (scénario B) : il n'a aucun accès au lecteur du poste. Il faut un agent local.

## 3. Contradictions avec les choix déjà faits

1. **Numéros des anciens documents.** Le cahier dit : « Ne jamais inventer automatiquement un numéro pour un ancien document. » Pourtant, les 3 578 actes de coupe repris (25/12/2026) ont reçu un numéro proposé, dans l'ordre des dates, sur instruction du 24/12. Les originaux n'en portent pas.
2. **Invalidation.** Le §5 la confie à « un responsable ou un administrateur ». Le §14.2 limite le responsable à la consultation. Aujourd'hui, l'agent décide « validé / non validé », et seul l'administrateur revient sur un acte validé.
3. **Statut par défaut des documents importés : VALIDE.** Les 53 201 actes relevés dans DRF TRANSPORT sont aujourd'hui dans un écran à part (« Anciens transports »), hors des statistiques des autorisations.
4. **Scénario B.** Il demande un agent local et une API. L'application fonctionne aujourd'hui en mode poste unique, avec une consolidation multi-postes.

## 4. Ordre des travaux proposé

1. Trancher les contradictions du §3.
2. **Documents** : statut administratif VALIDE / INVALIDÉ avec motif, date, auteur et rétablissement tracé ; numéro saisi plus tard ; recherche globale ; navigation par type et par année.
3. ~~**Départs de véhicules**~~ (abandonné à la demande du maître d'ouvrage) : départs rattachés à une autorisation de transport ; quantités autorisées, transportées, non transportées et annulées ; quantité disponible = quota − réservé par les autorisations en cours ; fiche opérateur et alertes.
4. **Directions préfectorales** : fiche, rattachement des coupes, filtres et statistiques par direction ; compléments des essences.
5. **Synchronisation** : bouton « synchroniser maintenant », table des passages et journal, écran de test des chemins.
6. **Scénario B**, si retenu : agent local en ligne de commande, API à jeton, file d'attente locale.
7. Tests de chaque étape, puis mise à jour des guides.
