# Hypothèses et points ouverts

Chaque ligne : le point, le choix retenu, et l'endroit où le changer.

## A. Points ouverts du document (1 à 19)

| N° | Point | Choix retenu | Où le changer |
| --- | --- | --- | --- |
| 1 | Nombre de types et de postes | Les 4 types des modèles analysés ; tout autre type s'ajoute par écran | Référentiels → Types d'autorisation |
| 2 | Sens de « BN », remise à zéro annuelle | « BN » est un simple suffixe ; remise à zéro annuelle activée | Type : suffixe, `remise_zero_annuelle` |
| 3 | Un dossier source = un seul type | Oui (H2) | Structure (`autorisations_source.type_transport_id`) |
| 4 | Autres modèles | Gabarit générique par famille pour tout nouveau type | Administration → Modèles de documents |
| 5 | Fichiers historiques .doc ou .docx | Les deux ; `.doc` converti si LibreOffice est installé, sinon mis « en erreur » (relançable) | `.env` `LIBREOFFICE_PATH` |
| 6 | Modèle Word ou Blade | Blade + DomPDF par défaut (LibreOffice absent du poste de développement) | `.env` `DOCUMENT_ENGINE` |
| 7 | « Wawa » et poste frontalier | Tranché par le modèle 2 : donnée des structures de suivi | Référentiels → Structures de suivi |
| 8 | Hébergement en ligne | Mode A (poste isolé) par défaut | `.env` `APP_MODE` |
| 9 | Papier pré-imprimé | Impression complète par défaut ; mode pré-imprimé disponible avec décalage par imprimante | Aperçu et impression ; positions dans `config/preimpression.php` |
| 10 | Vérification publique par QR | Désactivée par défaut | `.env` `PUBLIC_VERIFY_ENABLED` |
| 12 | Dépôts des smartphones | PDF, JPG, PNG ; taille maximale 15 Mo (pas de Google Docs) | Paramètres `depot_taille_max_mo` |
| 13 | « BN » / « T » / « Teck » | Champ `classement` du type ; ne change pas le dossier d'archive par défaut | Type : classement ; paramètre `archive_dossier_classement` |
| 14 | Numérotation et signature des modèles 3 et 4 | Numérotés par la direction, signataire en vigueur unique | Signataires ; `serie_numero` du type |
| 15 | Pages manquantes des modèles 3 et 4 | Gabarits avec les articles connus et une mention « suite à compléter » non imprimée ; liste de copie CAB, SG, IRF | Modèles de documents ; destinataires de copie |
| 16 | Quota sur la coupe | Non (`suivi_quota` = faux) ; le contrôle de quota n'est implémenté que pour les transports (H8) | — |
| 17 | Poste dédié pour la coupe | Non imposé (`poste_id` du type vide) | Type : poste |
| 18 | Renouvellement sans origine enregistrée | Origine facultative : une référence « autorisation d'origine » (numéro, date) suffit | `config/drf.php` `renouvellement_origine_obligatoire` |
| 19 | Autres types | Voir point 4 | — |

## B. Ambiguïtés relevées à la lecture

| Point | Choix retenu | Où le changer |
| --- | --- | --- |
| Modèles 3 et 4 : même série `/MERFPCCC/CAB/SG/DRF`, alors que le compteur est décrit « par type » | Un compteur **par série** et par année (RG01 précisée). La ligne de `compteurs_numero` est portée par le premier type de la série | Donner un `serie_numero` différent au type |
| `numero_complet` unique + remise à zéro annuelle : « 0001 BN/DRF/DADRF » reviendrait chaque année | Unicité sur (`annee`, `numero_complet`) | Migrations `transports`, `autorisations_coupe` |
| Format du numéro | `0123 BN/DRF/DADRF` ; suffixe commençant par `/` collé au numéro | Type : suffixe, longueur |
| Statut « archivé » cité dans la demande mais absent de RG07 | Statuts de RG07 seulement ; l'archivage est un état distinct (`chemin_archive`, file d'attente) | — |
| Tables renommées (`autorisations_source`…) mais colonnes `type_transport_id`, `autorisation_importation_id` | Noms de colonnes du document conservés | — |
| Portée d'un utilisateur sans type attribué | Il ne voit aucun dossier (sauf administrateur et directeur) | Utilisateurs : types attribués |
| Mot de passe oublié non prévu par le document | Réinitialisation par l'administrateur | — |
| `schema_champs` alors que `transports` n'a pas de colonne de données libres | Pour les transports, `schema_champs` choisit les blocs de l'assistant ; pour la coupe, les champs sont stockés dans `donnees` | Type : définition des champs |
| Versions des modèles, jeux de filtres, structure par défaut, décalage d'impression : aucune table prévue | Stockés dans `parametres` (et fichiers des modèles sur disque) | — |
| Modèle Blade téléversé | Accepté comme HTML à balises `${…}`, jamais compilé en PHP (sécurité) | — |
| Modèle de planche « MBB » | Libellé long « planches (MBB) » | Référentiels → Produits |
| Préfecture de suivi, signataire et itinéraire du type analysé (« à confirmer ») | Wawa ; signataire fictif ; itinéraire du document | Référentiels |
| Les listes | Pagination, tri et filtres serveur par fragments AJAX (DataTables non requis) | — |
| `drf-brand.css` importe Google Fonts | Import remplacé par `@font-face` local (Manrope Regular et Bold fournis) | `public/css/drf-brand.css` |

## C. Choix faits pendant la réalisation

| Point | Choix retenu | Où le changer |
| --- | --- | --- |
| **Textes fixes des gabarits** (N.B., obligations, rédaction des articles) | Le document de conception ne les décrit que sommairement : **rédaction provisoire, à remplacer par le texte officiel** avant toute émission réelle | `resources/views/documents/` ou modèle téléversé |
| Articles suivants des modèles 3 et 4 | Non reçus, donc absents | Idem |
| « Copier sans déplacer » (reprise) | Seule la copie est proposée : la règle interdit de modifier ou supprimer les originaux | — |
| Échantillon pilote | Les N premiers fichiers du lot (50 par défaut), pas un quota par année | Taille saisie au lancement |
| Lecture des anciens documents | Règles de reconnaissance construites sur la rédaction des modèles analysés ; à ajuster sur de vrais fichiers historiques | `app/Services/Reprise/ExtracteurService.php` |
| Reprise des actes de coupe | Lit numéro, date, bénéficiaire et nombre de pieds ; essences et références « Vu » non reprises | Idem |
| Validation automatique de la reprise | Désactivée (seuil 101) : tout passe par la vérification | Paramètres |
| Régularisation depuis la boîte de dépôt | Autorisations de transport seulement ; un acte de coupe se rattache par la reprise ou se saisit | `DepotService` |
| Consolidation | Lit un dossier accessible sur le disque (Drive synchronisé) | Statistiques → Consolidation |
| Numérotation et validité | Réglées par type, pas dans l'écran Paramètres | Référentiels → Types d'autorisation |
| Menus (demande après la première version) | Sept menus au plus ; chaque type de document actif est un sous-menu d’« Autorisations » (« Nouveau document », « Liste des documents ») ; les menus 4 et 5 du document sont réunis dans « Documents et reprise » | `config/menu.php`, `app/Support/Menu.php` |
| Nom du ministère à l'écran | Forme abrégée dans le bandeau et le pied de page ; les documents imprimés gardent l'en-tête officiel | `config/drf.php` `ministere_court` |
| Compte administrateur (demande du maître d’ouvrage, écart avec la matrice) | Peut saisir, établir, imprimer, gérer les importations, décider et **supprimer** un dossier établi ; n’annule pas | `config/droits.php` |
| Pas de registre des transports passés | Champ « déjà transporté avant » par produit sur la fiche d’importation (colonne ajoutée `lignes_source.quantite_anterieure`), compté dans le quota | Fiche d’importation |
| Rédaction de l’autorisation de transport de planches et chevrons | Reprise du document en usage à la direction (scan fourni par le maître d’ouvrage) ; le modèle Word téléchargeable reste le modèle simplifié | `documents/transport_planches.blade.php`, `BalisesService` |
| Page de présentation (demande du maître d’ouvrage, écart avec « aucune route sans authentification ») | `/presentation` est publique, sans aucune donnée de la base ; polices Kumbh Sans et Playfair Display chargées depuis Google Fonts | `presentation.blade.php`, `layouts/police.blade.php` |
| Reprise d’un document sans numéro ni date (demande du maître d’ouvrage) | Il est analysé à l’ouverture ; le formulaire propose le numéro suivant et la date de création du fichier Word (ou de modification si elle précède les références), tous deux modifiables ; en les vidant, « Valider » crée un brouillon | `RepriseService` | **Remplacé le 26/12/2026 (second cahier) : aucun numéro n’est plus proposé, seule la date l’est ; voir « Second cahier des charges ».**
| « Coupe rase » | Aucun type ne correspond : le type reste à choisir (créer le type dans les référentiels) | `ExtracteurService` |
| Saisie en masse (demande du maître d’ouvrage) | Un écran par type, une ligne par document, création en brouillon, tout ou rien | `/saisie-en-masse` |
| **Suppression du circuit de validation** (demande du maître d’ouvrage, remplace RG07 et la matrice) | Brouillon → établie → imprimée, ou annulée. Plus de soumission, de vérification ni de validation par le directeur ou le chef de division. Le numéro est attribué à l’établissement | `DossierService`, `DossierPolicy` |
| Décision « validé / non validé » | Dès que le dossier est établi (sans attendre l’impression), « Non validé » reste corrigeable ; une fois « Validé », seul l’administrateur revient dessus (y compris par le choix d’un lot, son annulation ou « Retenir cette version »). « Enregistrer et valider » fait tout en une fois. Seuls les validés entrent dans les statistiques | colonne `dossier_valide` |
| Quota d’un dossier établi mais pas encore décidé | Il **réserve** le quota, pour éviter d’établir deux fois la même quantité ; « non validé » le libère | `QuotaService`, vue `v_solde_importation` |
| Directeur | Consultation seule (dossiers, statistiques, registre, rapports, audit) | `config/droits.php` |
| Qui annule | L’agent de saisie seul | `config/droits.php` |
| Suppression d’un dossier établi | Administrateur seul, avec motif. Retiré des listes, statistiques et quotas ; numéro non réattribué ; JSON archivé marqué « supprime » (PDF conservé). Un brouillon reste abandonnable par qui le saisit | `DossierService::supprimer` |
| Choix pour un lot repris | S’applique aux dossiers déjà repris et, à la reprise, à ceux qui restent ; il ne reprend aucun document à la place de l’agent | Suivi du lot |
| **Trois profils** (demande du maître d’ouvrage, remplace les six de la conception) | Administrateur, directeur (consultation), agent de saisie. L’agent reçoit la reprise, le rapprochement, les archives, les rapports et le registre ; la consolidation multi-postes reste à l’administrateur | `config/droits.php` |

## Tableaux de bord par période (20/12/2026)

- Périodes proposées : aujourd'hui, semaine (du lundi au dimanche), mois, année (par défaut), tout, dates au choix ; la comparaison porte sur la période précédente de même nature.
- Les résultats (validés, quantités, pieds, volumes) sont rattachés à la date de signature de l'acte.
- Le travail effectué (saisies, reprises, établissements, dernières impressions, annulations) est rattaché à la date de l'opération ; un document repris est établi à la date de son acte.
- En attente de décision et brouillons du tableau de bord : tout ce qui reste à traiter, quelle que soit la période.
- Le directeur voit tous les fichiers du Drive, y compris ceux qui ne sont pas repris, sans pouvoir les reprendre.

## Anciens transports du dossier « DRF TRANSPORT » (24/12/2026)

- Le dossier contient aussi des documents sans rapport (musique, photos, rapports d'ateliers) : seuls les fichiers Word dont le chemin contient « transport » (ou « trasport ») sont lus. Un fichier lu qui ne contient aucune autorisation de transport est classé « autre document ».
- Les mêmes dossiers y sont copiés 4 ou 5 fois. Un fichier de même nom, même taille et même date est considéré comme une copie et n'est lu qu'une fois.
- Un même acte enregistré sous plusieurs noms (même bénéficiaire, mêmes produits, mêmes pièces, même lieu et même itinéraire) n'est compté qu'une fois ; les autres exemplaires sont des « doublons » consultables.
- Un acte sans bénéficiaire ou sans produits lisibles (modèle vierge) est « incomplet » et n'est pas compté.
- Le numéro et la date sont presque toujours laissés en blanc dans les fichiers Word (remplis à la main). L'année retenue est, dans l'ordre : la date de signature si elle est écrite ; la date la plus récente des pièces citées (quittance, constat, autorisation de coupe…), puisque l'acte les suit ; la date d'enregistrement du fichier ; une année lue dans le nom du dossier. La source de l'année est affichée pour chaque acte.
- L'origine des produits (coupe, constat ou quitus, importation, vente aux enchères, enlèvement, demande) est déduite des pièces citées. Les produits sont regroupés par famille (planches, chevrons, madriers, grumes…) d'après leur libellé.
- Ces actes forment un registre à part : ils ne sont ni numérotés ni comptés dans les quotas ni dans les statistiques des autorisations établies par l'application.
- Le téléphone du bénéficiaire n'est pas relevé et il est retiré du texte conservé.
- Les rédactions varient d'un acte à l'autre : « accordée à », « accordée Monsieur… » (sans « à »), « en faveur de » sont tous lus comme le bénéficiaire ; une quantité écrite seulement en lettres (« deux cent cinquante billes ») est convertie en chiffres. Un acte dont les produits ne sont pas chiffrés (« des planches ») reste « incomplet ».
- Les noms de région mal orthographiés (« Plateux », « Maritme ») sont ramenés à la région du Togo la plus proche ; une valeur qui ne ressemble à aucune région est gardée telle quelle.

## Surveillance des dossiers (24/12/2026)

- Un fichier est « nouveau » si son chemin n'a jamais été vu. Lire la taille et la date de chaque fichier prend plus de 10 minutes sur le Drive (27 888 fichiers) : les passages fréquents ne regardent donc que les nouveaux chemins, et le passage de la nuit contrôle aussi les fichiers modifiés.
- Dossier des coupes : seuls les fichiers Word (.doc, .docx, .docm) sont repris ; les autres (musique, images, .odt) sont ignorés. Un fichier dont le contenu est déjà dans un lot de reprise n'est pas ajouté une seconde fois. Rien n'est validé sans l'agent : les fichiers repris attendent sa vérification, comme pour une reprise lancée à la main (sauf si le score de validation automatique est abaissé).
- Les lots créés par la surveillance sont rattachés au premier compte administrateur.
- Anciens transports : la nouvelle version d'un fichier modifié est relue et l'ancienne retirée avec ses actes. La copie déjà rangée n'est pas effacée ; la nouvelle est rangée à côté.
- Organisation COUPES / TRANSPORTS (choix du 24/12/2026) : un dossier par type, puis par année. Pour les anciens transports, le « type » est l'origine des produits (coupe, importation, constat ou quitus, enlèvement, demande, autre). Rien de l'existant n'est déplacé : les dossiers déjà archivés (`<TYPE>/<année>/` à la racine), les copies de `_TRANSPORTS_PAR_ANNEE` et les dossiers « COUPE … 2026 » restent où ils sont.
- Année d'un fichier de coupe repris : celle de la date de signature lue ; à défaut, celle de la date du fichier. Type non reconnu : `COUPES/A_CLASSER/`. Un fichier de DOSSIERS_COUPE reconnu comme transport est rangé dans `TRANSPORTS/<type>/<année>/`, comme les transports établis par l'application. Une copie rangée n'est pas déplacée si l'agent corrige ensuite le type ou la date.
- Un document de coupe validé depuis la reprise est en plus déposé par l'application sous son numéro (`<TYPE>-<année>-<numéro>`) dans le même dossier : l'original rangé et le document numéroté s'y trouvent côte à côte.
- Base de données : on reste sur MySQL (choix du 24/12/2026).
- Type d'un document repris : d'abord d'après son titre (« AUTORISATION DE COUPE RASE », « RENOUVELLEMENT D'AUTORISATION DE DÉGAGEMENT »…), à défaut d'après les mots du début du texte (`ExtracteurService::typeParTitre`).
- Reprise de DOSSIERS_COUPE (25/12/2026, sur instruction : « pas besoin de vérifier ») : documents validés sans vérification par l'agent, comme la première reprise. Numéro et date absents des originaux : date tirée du fichier ; les numéros alors proposés ont été retirés le 26/12/2026 (voir ci-dessous). Écartés : doublons (même texte, ou même acte, bénéficiaire, quantités et lieu), bénéficiaire non lu, titre non reconnu, transports. Après validation, la copie rangée est déplacée dans le dossier type/année de l'acte validé.
- Nouveaux fichiers de DOSSIERS_COUPE (choix du 25/12/2026) : validés automatiquement selon les mêmes règles (paramètre « Surveillance : nouveaux actes de coupe », activé sur le poste de la DRF, désactivé par défaut à l'installation). Les dossiers ainsi créés sont marqués « non vérifiés ». Restent à l'agent : type non reconnu, transport, bénéficiaire non lu, validation refusée.
- Un fichier pas encore téléchargé par Google Drive (illisible au moment du passage) est repris au passage suivant.

## Second cahier des charges (« prompt maître », 26/12/2026)

Audit et plan : `docs/AUDIT_CAHIER_2.md`. Décisions du maître d'ouvrage :
- Aucun numéro n'est inventé pour un ancien document. Les numéros proposés aux 3 578 actes de coupe repris ont été retirés : les actes restent validés et comptés, « Sans numéro ». Leurs fichiers sont nommés `<TYPE>-<année>-SN<identifiant>` (`ArchiveService::nomBase`). Le vrai numéro se renseigne ou se corrige plus tard (« Renseigner le numéro », droit `dossier.numeroter` : agent et administrateur). Il doit être libre pour l'année ; les fichiers sont alors renommés et l'opération est tracée. Les tables touchées ont été sauvegardées avant l'opération (`storage/app/sauvegarde_avant_retrait_numeros_2026-12-26.sql`).
- Les actes établis par l'application gardent leur numérotation automatique.
- L'invalidation, avec motif, et le rétablissement sont ouverts à l'agent, au responsable (actuel directeur) et à l'administrateur.
- Les anciens transports de DRF TRANSPORT deviennent des documents VALIDE, invalidables, comptés à part (« historique ») et sans quota.
- Le scénario B (agent local et serveur distant) est reporté ; l'application reste installée sur le poste qui a Google Drive (scénario A).
- **Pas de départs de véhicules** : l'application ne suit pas les départs (décision du maître d'ouvrage, contrairement au §7 du second cahier). Le quota consommé est la quantité des autorisations de transport établies et non invalidées, plus la quantité antérieure ; une autorisation annulée ou invalidée rend tout au quota.
- Menus distincts « Autorisations de coupe » et « Autorisations de transport » (sept menus au plus ; les importations et quotas ont leur propre menu depuis le 26/12/2026). Les anciens transports de DRF TRANSPORT y figurent par origine des produits, avec leur navigation par année.
- **Les transports du Drive sont des autorisations de transport comme les autres** (demande du 26/12/2026) : plus de menu « Anciens transports ». Chaque acte lu dans DRF TRANSPORT reçoit un type d'après son titre (« … de billes de teck »), à défaut d'après son produit principal (`TypeTransportService`). Les types absents sont créés désactivés et ajoutés à la portée des agents qui voyaient déjà tous les types de transport. Le menu « Autorisations de transport » liste les types présents dans le Drive ; la liste des autorisations de transport montre ensemble les actes saisis et les actes lus dans le Drive (filtre « Origine ») ; le tableau de bord les compte dans leur type. Un nouveau fichier du Drive y apparaît après le passage de la surveillance ou « Vérifier le Drive ».
- « Ajoutées récemment » : actes ajoutés dans l'application depuis 30 jours (saisis, ou lus dans le Drive par la surveillance), les plus récents d'abord. Les reprises initiales (20, 24 et 25/12/2026) y figurent jusqu'à ce qu'elles aient plus de 30 jours.
- Menus retirés : « Documents et reprise » (ses outils sont dans Administration, groupe « Drive et reprise »), « Registre et exports » et « Consolidation multi-postes » (pages conservées, sans entrée de menu).
- Tous les types de coupe sont actifs : chacun propose « Nouveau document » (même gabarit que la coupe d'éclaircie, avec son propre titre).
- **Référentiel des préfectures** (Référentiels → Territoire → Préfectures) : nom, région, direction préfectorale liée ; initialisé depuis `config/drf.php`. Les actes de coupe et les transports lus dans le Drive y sont rattachés d'après la préfecture lue (à défaut, pour une coupe, par sa direction) ; les transports saisis par leur direction préfectorale. Ajouter ou corriger une préfecture rattache aussitôt les actes qui la citent. Rapport « Par préfecture » (Statistiques → Rapports détaillés, export Excel et PDF), avec une ligne « Préfecture non reconnue ».
- « Vérifier le Drive » : la vérification tourne en tâche de fond (inventaire, lecture, rangement) ; un bandeau dans la liste des autorisations de transport affiche l'étape et le nombre de fichiers lus, puis le résultat.
- Listes déroulantes : Select2 partout (recherche dans les options), sauf `data-natif`.
- Directions préfectorales : la préfecture d'un acte n'est reconnue que si elle commence par une préfecture de la liste officielle (`config/drf.php`, `prefectures`) ; le reste du texte lu n'est jamais repris.
- Chart.js ne remplace pas ApexCharts : ce serait reconstruire l'existant sans gain fonctionnel. DataTables (2.1.8, téléchargé avec l'accord du maître d'ouvrage) ajoute tri et recherche aux tableaux ; les listes paginées par le serveur gardent leurs filtres et leur pagination.

- **Tous les types de transport proposent « Nouveau document »** : les types reconnus dans le Drive (madriers, grumes et grumelles, huit carrés, perches/poteaux/pieux, bois de chauffe et charbon, autres) sont activés avec le gabarit générique de transport. Leurs produits portent les libellés les plus fréquents des actes du Drive (« grumes de teck », « grumelles de teck », « madriers », « perches de teck », « stères de bois de feu »…) ; « Autres autorisations de transport » accepte tous les produits. Pour ces types, le contrôle de dépassement de quota n'est pas appliqué (suivi seulement) ; il reste à activer type par type (Référentiels → Types d'autorisation) si la DRF le souhaite.
- **Menu « Importations et quotas »** (septième menu) : autorisations d'importation (nouvelle, toutes, ouvertes, soldées, annulées) et suivi des quotas (situation par importation, importations sous le seuil d'alerte, quittances). La fiche d'une importation commence par la situation de son quota (relevé Excel et PDF) et ses transports rattachés ; la liste affiche le taux consommé. Un transport consomme toujours le quota d'une importation : si aucune importation n'est ouverte pour le type choisi, l'assistant le signale et renvoie vers la saisie de l'importation.
- Le menu « Tableau de bord » est un lien direct vers la vue d'ensemble (un menu à une seule page n'a pas de sous-menu).
- **Statistiques : les transports du Drive sont comptés** avec les transports saisis (total, courbe, opérateurs, itinéraires, origine). Les quantités des actes du Drive sont regroupées par famille de produits lue (grumes, planches, chevrons…), car leurs libellés ne correspondent pas aux produits du référentiel ; le filtre « Produit » (référentiel) et le filtre « Source » ne s'appliquent qu'aux transports saisis. Un acte qui ne porte qu'une année entre dans le total mais pas sur la courbe. Au-delà de dix ans, la courbe passe à un point par année.
- **Filtre « Opérateur » des autorisations de transport** : recherche au fil de la saisie dans les opérateurs enregistrés et dans les noms de bénéficiaires lus dans les actes du Drive (6 763 noms, trop pour une liste complète). Un nom du Drive filtre les actes qui portent exactement ce nom.
- 26/12/2026 : à la demande du maître d'ouvrage, les données saisies pour essai ont été supprimées de la base (un brouillon de transport, une autorisation d'importation, sa quittance et leurs liaisons) ; le scan joint est resté dans le Drive, le journal d'audit est conservé.
- **Autorisation de coupe citée par un transport du Drive** : la fiche du transport affiche le numéro et la date lus dans l'acte. Les actes de coupe repris ne portant pas de numéro, la coupe n'est rattachée que si un seul acte de coupe a été signé ce jour-là pour le même bénéficiaire (mots du nom en commun) : elle est alors présentée comme « probable » ; son détail (résumé, pièces, aperçu) s’ouvre dans une fenêtre modale sans quitter le transport, et un avertissement si la préfecture ou la nature de la coupe diffère. Sinon rien n'est rattaché ; un lien ouvre les actes de coupe signés ce jour-là. Sur les données actuelles, très peu de transports trouvent leur coupe : la plupart citent des coupes (ODEF, DRERFC, 2005-2012) absentes des actes de coupe repris.
- Écran « Rapports détaillés » retiré du menu Statistiques (demande du 26/12/2026). Le rapport par préfecture reste accessible par le bouton « Rapport par préfecture » du référentiel des préfectures.
- **Performances (26/12/2026)** : hors production, tout chargement paresseux d'une relation (requête N+1) fait échouer les tests et est journalisé en développement (`storage/logs/n_plus_un-*.log`) sans bloquer la page. Relations chargées d'avance (`with()`, colonnes utiles seulement) ; les éléments d'un lot connaissent leur lot (`chaperone`). Paramètres lus en une requête. Index ajoutés (migrations 044 et 045) sur les colonnes filtrées, jointes ou triées : actes du Drive par statut/validité et date de l'acte (index sur l'expression `COALESCE(date_signature, date_reference)`), date d'ajout, bénéficiaire ; actes validés par date ; files de la reprise. Statistiques des coupes calculées par MySQL. Le parcours des dossiers du Drive (plusieurs secondes) est gardé dix minutes (bouton « Relire le Drive »).
- **Cache des chiffres du Drive** (`App\Support\CacheDrive`) : comptes et regroupements des actes de transport du Drive (tableau de bord, statistiques, rapport par préfecture) gardés dix minutes au plus. Ils sont recalculés aussitôt après la lecture d'un fichier, le dédoublonnage, le classement par type, le rattachement des préfectures et l'invalidation ou le rétablissement d'un acte. Les chiffres des actes saisis dans l'application ne sont jamais mis en cache. Le cache n'accepte que des conteneurs de données (`Collection`, `stdClass`).
- **Guides en PDF dans l'application** (demande du 26/12/2026) : chaque profil télécharge le guide de son profil depuis le menu sous son nom (`/guide`, connexion obligatoire) ; l'administrateur peut télécharger les trois ; un profil ne peut pas télécharger le guide d'un autre. Les PDF sont servis par l'application depuis `docs/` (jamais exposé directement) ; les versions Word restent dans `docs/`. Les captures des guides viennent uniquement de la base de démonstration fictive `autorisation_drf_guide`, à laquelle une autorisation de coupe fictive (avec un original Word fictif) a été ajoutée pour illustrer la coupe citée par un transport.
- **Autorisations citées et quotas (29/12/2026)** : une autorisation citée est identifiée par sa nature (coupe ou importation), son numéro normalisé (majuscules, sans espaces ni zéros en tête, séparateurs unifiés) et l'année de sa date ; sans numéro, par la date et le nom du bénéficiaire. Un transport qui cite deux coupes compte pour chacune. Un acte recopié à l'identique (mêmes quantités totale, déjà transportée et transportée) n'est compté qu'une fois. Les actes d'une même autorisation qui portent des quantités totales différentes (renouvellement) forment des séries calculées séparément puis additionnées ; dans une série, la quantité transportée est le plus grand cumul « déjà transporté + transporté » lu, ou la somme des actes si le cumul n'est pas écrit. « Quota dépassé » : un acte au moins va au-delà de la quantité totale de sa série ; « atteint » : toutes les séries sont épuisées ; « inconnu » : aucune quantité totale lue. Certains documents du Drive se contredisent : ces chiffres ne valent que ce que valent les actes.
- **Coupe citée rattachée à un acte de coupe** : fenêtre élargie à 30 jours autour de la date citée (au lieu du même jour), à condition qu'un seul acte du même bénéficiaire (mots du nom en commun) s'y trouve ; le plus proche est retenu et l'écart en jours affiché. Sur les données de développement (29/12/2026) : 334 coupes citées rattachées sur 2 609 ; 39 669 transports retenus, 37 511 liens, 36 637 quittances relevées.
- **Importations reconstituées** : le Drive ne contenant pas les autorisations d'importation, elles sont reconstituées depuis les transports qui les citent (numéro, date, bénéficiaire, quantités, quittances). Elles sont listées avec les importations saisies, marquées « Reconstituée depuis le Drive », en lecture seule ; leur statut suit le quota (ouverte si non atteint ou inconnu, soldée si atteint ou dépassé).
- **Rangement des transports du Drive** : par sous-dossier du Drive (deuxième niveau du chemin, par exemple « Transport EXO ») puis par année ; un fichier qui contient des actes de plusieurs années est copié dans chaque année. Les menus de l'application restent organisés par produit. Les anciennes copies (`_TRANSPORTS_PAR_ANNEE`, `TRANSPORTS/<origine>/`) ne sont ni déplacées ni supprimées.
- **Dossier DOCUMENTS2** : absent du Drive au 29/12/2026 ; ses 13 933 actes ont été retirés de la base à la demande du maître d'ouvrage (inventaire complet), les originaux n'étant plus disponibles.
