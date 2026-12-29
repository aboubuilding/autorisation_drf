# DRF Gestion — autorisations forestières

Saisie, numérotation, impression, archivage et suivi des autorisations de transport, de coupe et de dégagement.
La conception de référence est dans [docs/CONCEPTION.md](docs/CONCEPTION.md), l'état d'avancement dans [docs/SUIVI.md](docs/SUIVI.md),
les choix pris sur les points ouverts dans [docs/HYPOTHESES.md](docs/HYPOTHESES.md).

## Installation (Windows, Laragon)

Prérequis : Laragon avec PHP 8.3 ou plus (extensions gd, zip, fileinfo, pdo_mysql), MySQL 8 et Composer. LibreOffice est facultatif
(moteur Word, lecture des anciens fichiers `.doc`).

```sh
composer install
copy .env.example .env
php artisan key:generate
```

Créez la base `autorisation_drf` (utf8mb4), vérifiez les variables `DB_*` du fichier `.env`, puis :

```sh
php artisan migrate --seed
php artisan serve
```

L'application répond sur http://127.0.0.1:8000.

### Compte administrateur de démarrage

| Adresse | Mot de passe |
| --- | --- |
| admin@drf.test | Admin@2026 |

**Changez ce mot de passe dès la première connexion en production.**

### Jeu de démonstration (fictif)

```sh
php artisan db:seed --class=DemoSeeder
```

Trois profils : administrateur, directeur, agent de saisie. Comptes `directeur@drf.test` et `agent.saisie@drf.test`,
mot de passe `Demo@2026`. Ne pas charger ce jeu sur une base de production.

Il n'y a pas de circuit de validation : l'agent saisit, établit (numérote) et imprime, puis indique « Dossier validé » ou « Non validé » (ou fait tout en une fois avec « Enregistrer et valider »). Il est le seul à annuler ; seul l'administrateur peut supprimer un dossier établi ou revenir sur un dossier validé. L'invalidation motivée et le rétablissement sont ouverts aux trois profils. Seuls les dossiers validés (et non invalidés) entrent dans les statistiques. Le compte directeur consulte. Aucun numéro n'est inventé pour un ancien document : les actes repris sans numéro sont « Sans numéro » ; les actes établis par l'application sont numérotés automatiquement. L'application ne suit pas les départs de véhicules.

## Guides d'utilisation

- [Guide de l'administrateur](docs/GUIDE_ADMINISTRATEUR.pdf) (aussi en Word)
- [Guide de l'agent de saisie](docs/GUIDE_AGENT.pdf) (aussi en Word)
- [Guide du directeur](docs/GUIDE_DIRECTEUR.pdf) (aussi en Word)

Mis à jour le 26/12/2026 (menus, transports du Drive, importations et quotas, coupe citée, statistiques). Dans l'application, chaque profil télécharge son guide en PDF depuis le menu sous son nom (`/guide`, connexion obligatoire) ; l'administrateur dispose des trois. Les fichiers sont servis depuis `docs/`, qui n'est pas exposé par le serveur web : ils doivent rester présents dans ce dossier.

## Écrans ajoutés

- `/presentation` : page publique de présentation, vue d'abord par un visiteur non connecté.
- `/saisie-en-masse` : plusieurs brouillons d'un même type en une seule saisie.
- Reprise : un document est analysé à son ouverture ; aucun numéro n'est proposé quand le fichier n'en porte pas (« Renseigner le numéro » plus tard).
- Autorisations de transport lues dans le dossier « DRF TRANSPORT » : dans la liste des autorisations de transport (filtre « Origine »), avec leur fiche (`/anciens-transports/{id}`) et l'autorisation de coupe citée quand elle est retrouvée.
- Menu « Importations et quotas » : autorisations d'importation et suivi des quotas.
- `/guide` : guide d'utilisation du profil, en PDF.
- `/activite-du-jour` : autorisations de coupe et de transport signées ou ajoutées dans la journée (transports lus dans le Drive compris), avec les chiffres du jour ; un jour passé peut être choisi. Ouvert depuis le bouton « Activité du jour » de la vue d'ensemble ; rechargé toutes les cinq minutes quand il montre aujourd'hui.

L'interface utilise Kumbh Sans pour le texte et Playfair Display pour les titres, chargées depuis Google Fonts (polices du système hors connexion). Les documents officiels générés en PDF gardent leurs propres polices.

## Tâches planifiées

Indispensables pour la boîte de dépôt, les reprises d'archivage, les analyses de lots, le rapprochement et les sauvegardes :

```sh
php artisan schedule:work
```

Sur un poste permanent, créez une tâche du Planificateur Windows qui exécute `php artisan schedule:run` chaque minute.

| Commande | Rôle | Fréquence |
| --- | --- | --- |
| `drf:depot` | relève `_A_TRAITER` | toutes les `INBOX_SCAN_MINUTES` |
| `drf:archiver` | relance les archivages en attente | 10 minutes |
| `drf:sauvegarder` | sauvegarde MySQL vers `_SAUVEGARDES/<Poste>/` | 12 h 30 |
| `drf:rapprocher` | compare la base et le Drive | 12 h |
| `drf:surveiller` | détecte les fichiers Word ajoutés dans le dossier des coupes surveillé et dans le dossier des anciens transports | toutes les 15 min (paramètre « Surveillance des dossiers ») |
| `drf:surveiller --complet` | même passage, en contrôlant aussi les fichiers déjà connus pour reprendre ceux qui ont été modifiés | 2 h |
| `drf:transports-historiques` | lecture complète du dossier des anciens transports (bouton « Vérifier le dossier ») | à la demande |
| `drf:consolider` | importe les JSON des postes (mode central, si planifié) | 13 h |
| `queue:work --stop-when-empty` | file d'attente | chaque minute |

## Réglages du fichier .env

| Variable | Rôle |
| --- | --- |
| `POSTE_CODE` | code du poste (modifiable aussi dans Administration → Paramètres) |
| `APP_MODE` | `poste` (A), `serveur` (B) ou `central` (C) |
| `ARCHIVE_DRIVER` | `local` (dossier synchronisé par Drive pour ordinateur) ou `gdrive` (API) |
| `ARCHIVE_PATH` | dossier racine des archives, par exemple `G:\Mon Drive\Autorisations` |
| `GOOGLE_DRIVE_SERVICE_ACCOUNT`, `GOOGLE_DRIVE_FOLDER_ID` | fichier JSON du compte de service et dossier partagé (mode `gdrive`) |
| `DOCUMENT_ENGINE` | `blade` (défaut) ou `word` (nécessite LibreOffice) |
| `LIBREOFFICE_PATH`, `MYSQLDUMP_PATH` | chemins des outils |
| `PUBLIC_VERIFY_ENABLED` | page publique de vérification par code QR |
| `INBOX_SCAN_MINUTES` | fréquence de lecture de la boîte de dépôt |

## Modes de déploiement

- **A, poste isolé** : tout sur le poste, archives dans le dossier Drive synchronisé.
- **B, serveur** : même code sur un serveur du réseau (IP fixe, serveur web pointant sur `public/`, `APP_DEBUG=false`).
- **C, central** : instance qui consolide les dossiers Drive des postes (Statistiques → Consolidation multi-postes). L'import est idempotent par UUID.

## Restauration d'une sauvegarde

```sh
mysql -u root -p autorisation_drf < drf-AAAAMMJJ-HHMMSS.sql
```

Testez la restauration sur une base à part, puis consignez le test dans Administration → Sauvegardes et état du système.

## Reprise de l'historique

1. Sauvegardez le Drive.
2. Copiez les anciens documents dans un sous-dossier de l'archive (par exemple `ANCIENS`).
3. Reprise → Nouveau lot : inventaire, pilote sur un échantillon, puis analyse complète.
4. Vérification des documents, rapport de migration, clôture.

Pour chaque document, ou pour tout un lot depuis son suivi, on indique si les dossiers ont été validés.

Les originaux ne sont jamais modifiés ; une copie intacte est placée dans `_HISTORIQUE_ORIGINAUX`.

## Autorisations de transport du Drive (« DOSSIERS_COUPE » et « TRANSPORT 2014 - 2015 »)

1. Administration → Paramètres → Drive : « Dossier racine des transports du Drive », par exemple `H:\Mon Drive`, et « Dossiers lus » (un par ligne), par exemple `DOSSIERS_COUPE` et `TRANSPORT 2014 - 2015`. Sans dossier listé, tout fichier dont le chemin contient « transport » est lu sous la racine.
2. Autorisations de transport → liste → « Vérifier le Drive », ou en ligne de commande :

```sh
php artisan drf:transports-historiques            # inventaire, lecture, rangement
php artisan drf:transports-historiques --lire --limite=50   # essai sur 50 fichiers
```

- Seuls les fichiers Word (.doc, .docx) des dossiers listés sont lus. Les .doc sont lus sans LibreOffice. Un fichier d'un dossier retiré de la liste (ou disparu du Drive) est oublié avec ses actes lors de l'inventaire complet.
- Un fichier regroupe en général toutes les autorisations d'un même type demandées par un opérateur (par exemple `Transport EXO/<opérateur>.docx`) ; chaque acte est relevé séparément.
- Les copies d'un même fichier (même nom, même taille, même date) ne sont lues qu'une fois ; un même acte présent dans plusieurs fichiers n'est compté qu'une fois.
- Pour chaque acte : bénéficiaire, produits et quantités, pièces citées (numéro et date), lieu, itinéraire, taxes, quantités totale, déjà transportée, transportée et restante. Le téléphone n'est pas relevé.
- Les originaux ne sont jamais modifiés ; une copie est rangée dans `TRANSPORTS/<sous-dossier du Drive>/<année>/` du dossier des autorisations (par exemple `TRANSPORTS/Transport EXO/2017/`), une copie par année d'acte contenue dans le fichier. Les copies faites avant le 24/12/2026 restent dans `_TRANSPORTS_PAR_ANNEE/<année>/<origine>/`.
- `php artisan drf:transports-historiques --liens` reconstitue les autorisations citées (voir ci-dessous) ; c'est fait aussi après chaque lecture.

### Autorisations de coupe et d'importation citées, quotas et quittances

Chaque autorisation de transport du Drive est liée à l'autorisation de coupe ou d'importation qu'elle cite (numéro et date lus dans l'acte) et à sa quittance. Plusieurs transports d'une même coupe sont regroupés, ce qui permet de suivre le quota :
- quantité autorisée = quantité totale portée par les actes ; quantité transportée = cumul « déjà transporté + transporté » du dernier acte ; un acte recopié deux fois n'est compté qu'une fois ; quand une même coupe a été renouvelée avec une autre quantité totale, chaque série est calculée à part puis additionnée ;
- statut : « Quota non atteint », « Quota atteint », « Quota dépassé » (un acte va au-delà de la quantité totale), ou « Quota inconnu » (aucune quantité totale lue) ;
- la coupe citée est rattachée à un acte de coupe de l'application (qui ne porte pas de numéro) quand un seul acte du même bénéficiaire a été signé dans les 30 jours qui précèdent ou suivent la date citée ; l'écart en jours est affiché ;
- le Drive ne contient pas les autorisations d'importation : elles sont reconstituées depuis les transports qui les citent et présentées dans Importations et quotas avec la mention « Reconstituée depuis le Drive ».

Écrans : Autorisations de coupe → « Quotas des coupes citées par les transports » ; Importations et quotas → « Reconstituées depuis le Drive » ; colonne « Liée à » des listes de transports (lien vers l'acte de coupe s'il existe, sinon simple mention ; numéro de quittance) ; carte « Autorisations de transport liées » dans le détail d'un acte de coupe ; cartes « Autorisations liées » et quotas dans les statistiques.
- La lecture complète d'un grand dossier prend du temps (environ 0,75 s par fichier sur un Drive en ligne) : elle se poursuit en tâche de fond, par tranches.

## Organisation du dossier des autorisations

```
Autorisations/
  COUPES/
    COUPE_ECLAIRCIE/2026/   COUPE_RASE/2026/   …   (un dossier par type d'autorisation, puis par année)
    A_CLASSER/2026/                               (fichier repris dont le type n'a pas été reconnu)
  TRANSPORTS/
    TRANSPORT_PLANCHES_CHEVRONS/2026/   TRANSPORT_BILLES_TECK/2026/   (transports établis par l'application, ou repris et reconnus comme transports)
    Transport EXO/2017/   AUTORISATION DIMPORTATION/2019/   …      (transports du Drive, par sous-dossier du Drive puis par année)
  _HISTORIQUE_ORIGINAUX/  _SAUVEGARDES/  _A_TRAITER/  …          (dossiers tenus par l'application)
```

Les documents établis par l'application y sont déposés (`<TYPE>-<année>-<numéro>.pdf` et `.json`). Les dossiers archivés avant cette organisation gardent leur place (`<TYPE>/<année>/` à la racine) ; rien n'a été déplacé.

## Surveillance des dossiers (nouveaux fichiers)

Administration → Paramètres → Drive :
- « Dossiers des coupes surveillés » (un par ligne), par exemple `H:\Mon Drive\DOSSIERS_COUPE` et `H:\Mon Drive\TRANSPORT 2014 - 2015\AUTORISATION DE COUPE` ;
- les dossiers des transports du Drive (voir plus haut) ;
- « Surveillance des dossiers (minutes) » : 15 par défaut ;
- « Surveillance : nouveaux actes de coupe » : « À vérifier par l’agent » (par défaut) ou « Validés automatiquement ».

Le planificateur (`php artisan schedule:work`) doit tourner. À chaque passage (environ 15 secondes quand rien n'a changé) :
- un fichier Word ajouté au dossier des coupes est copié intact dans `_HISTORIQUE_ORIGINAUX`, placé dans un lot de reprise (un lot par sous-dossier, « … (surveillance du jj/mm/aaaa) ») et analysé ; une copie est alors rangée dans `COUPES/<type reconnu>/<année>/`. Il apparaît dans Documents et reprise et dans « Actes sur le Drive », prêt à être vérifié et validé par l'agent. En validation automatique, chaque acte de coupe reconnu (type lu dans le titre, bénéficiaire lu) est validé avec le numéro suivant de l'année et la date du fichier, marqué « non vérifié », et compté dans les statistiques ; un acte identique à un acte enregistré (même type, bénéficiaire, quantités et lieu) est écarté comme doublon ; les autres restent à vérifier par l'agent. Un fichier déjà présent dans un lot (même contenu) n'est pas repris deux fois ;
- un fichier ajouté aux dossiers des transports est lu, ses actes relevés, les autorisations citées et leurs quotas recalculés, et une copie rangée dans `TRANSPORTS/<sous-dossier du Drive>/<année>/`.

Le passage de la nuit (2 h) contrôle aussi la taille et la date des fichiers déjà connus : un fichier modifié à la même place est repris. La dernière exécution est affichée dans Administration → Système.

```sh
php artisan drf:surveiller             # passage rapide (nouveaux fichiers)
php artisan drf:surveiller --complet   # avec les fichiers modifiés
```

## Impression directe (sans fenêtre)

Sur le poste, définir l'imprimante par défaut de Windows puis ouvrir l'application par un raccourci Chrome :

```
"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing --user-data-dir="C:\DRF-impression" --app=http://127.0.0.1:8000
```

## Tests

Créez la base `autorisation_drf_test`, puis :

```sh
php artisan test
```

## Avant la mise en service

- Remplacer les textes réglementaires des gabarits (paragraphes N.B., obligations, articles) par les textes officiels.
- Saisir les signataires, les opérateurs et les coordonnées de la direction.
- Passer `APP_ENV=production`, `APP_DEBUG=false`.
- Comparer une impression d'essai de chaque type avec le document papier actuel.
