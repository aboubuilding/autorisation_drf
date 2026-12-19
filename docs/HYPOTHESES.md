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
| 11 | Un ou deux niveaux | 2 niveaux pour les transports, 2 pour la coupe | Type : `niveaux_validation` |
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
| Deux niveaux de validation sans statut « vérifié » | `a_verifier` + `verifie = true` signifie « vérifié, à valider » | — |
| Tables renommées (`autorisations_source`…) mais colonnes `type_transport_id`, `autorisation_importation_id` | Noms de colonnes du document conservés | — |
| Validation par le chef de division « paramétrable » | Désactivée par défaut | Paramètre `validation_chef` |
| Portée d'un agent d'archives ou d'un utilisateur sans type attribué | Agent d'archives sans type = tous ; les autres sans type ne voient aucun dossier (sauf administrateur et directeur) | Utilisateurs : types attribués |
| Compte administrateur : la matrice lui interdit la saisie et la validation | Respecté ; le `DemoSeeder` crée un compte par profil | `config/droits.php` |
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

