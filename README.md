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

Comptes `directeur@drf.test`, `chef.division@drf.test`, `agent.saisie@drf.test`, `agent.archives@drf.test`, `consultant@drf.test`,
mot de passe `Demo@2026`. Ne pas charger ce jeu sur une base de production.

L'administrateur configure l'application mais ne saisit ni ne valide d'autorisation (matrice des droits).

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

Les originaux ne sont jamais modifiés ; une copie intacte est placée dans `_HISTORIQUE_ORIGINAUX`.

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
