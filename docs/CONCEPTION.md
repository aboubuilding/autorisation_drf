# Application de gestion des autorisations forestières — Document de conception

Dec 18, 2026 · @Adanlete

## Contexte et objectifs

L’application remplace la rédaction manuelle des autorisations sous Word : l’agent saisit uniquement les parties variables, le document officiel est imprimé automatiquement, le numéro est attribué sans doublon et les quantités autorisées sont suivies en temps réel.

**Situation actuelle**

- Les autorisations (par exemple le transport de planches et de chevrons) sont rédigées dans Word, avec des parties fixes (en-tête, textes réglementaires, rubrique N.B., bloc de signature) et des parties variables (opérateur, quantités, références, itinéraire, dates).
- Le numéro est attribué à la main, et aucun outil ne suit les quantités autorisées à l’importation ni celles déjà transportées.
- Les documents sont rangés dans un Drive ; aucune statistique n’existe sans dépouillement manuel.
- Chaque type de transport est traité sur un poste dédié. Les postes sont répartis dans trois bâtiments, dont aucun réseau WiFi ne couvre l’ensemble.

**Révision après la première version (demande du maître d’ouvrage)** : le circuit de validation est supprimé (voir RG07, RG09, RG26, RG27 et la matrice des droits). Il n’y a plus que trois profils (administrateur, directeur, agent de saisie) : dans les tableaux d’écrans, « chef », « archives » et « consultant » désignent désormais l’agent de saisie.

**Objectifs**

| Réf. | Objectif | Résultat attendu |
| --- | --- | --- |
| O1 | Générer le document | Saisie des seules parties variables ; Word et PDF produits au format officiel |
| O2 | Numéroter automatiquement | Un numéro unique par type de transport et par année, attribué à l’établissement du document |
| O3 | Suivre les quotas | Chaque transport est une tranche d’une autorisation d’importation ; total, déjà transporté, acquitté et restant sont calculés ; tout dépassement est bloqué |
| O4 | Archiver de façon structurée | À chaque établissement, un PDF et un JSON sont déposés dans Drive, rangés par type et par année |
| O5 | Produire des statistiques en temps réel | Tableaux de bord calculés depuis MySQL : volumes par produit, opérateur, itinéraire et période, état des quotas |
| O6 | Déployer de façon évolutive | Poste isolé, serveur sur le WiFi ou en ligne, avec le même code et une configuration différente |
| O7 | Reprendre l’existant | Lecture des anciens documents Word du Drive pour les classer et alimenter les statistiques ; boîte de dépôt pour les documents déposés depuis un smartphone |
| O8 | Tracer et contrôler | Historique de chaque action, annulation motivée, réimpression tracée, rapprochement entre la base et le Drive |

**Indicateurs de réussite proposés (à valider)**

- Aucun doublon de numéro.
- 100 % des transports rattachés à une autorisation d’importation et à une quittance.
- Émission d’une autorisation courante en moins de 3 minutes.
- Au moins 90 % des anciens documents lus automatiquement lors du pilote de reprise.

## Périmètre, hypothèses et documents analysés

La première version couvre l’émission, le suivi et l’archivage de deux familles d’autorisations : les autorisations de transport, avec suivi de quota, et les autorisations de coupe et de dégagement. Elle s’appuie sur quatre modèles analysés.

**Documents analysés**

| Modèle | Famille | État | Remarque |
| --- | --- | --- | --- |
| 1. Autorisation de transport de planches et chevrons (série BN) | Transport | Analysé | Une page ; parties variables repérées par les zones colorées |
| 2. Autorisation de transport de billes de teck (série T) | Transport | Analysé | Une page, photographiée de biais ; mêmes principes que le modèle 1, avec un autre dossier source |
| 3. Renouvellement d’autorisation de dégagement | Coupe et dégagement | Page 1 seulement | Articles suivants, signature et liste de copie non reçus |
| 4. Autorisation de coupe d’éclaircie sélective | Coupe et dégagement | Page 1 seulement | Suite de l’article 3, signature et liste de copie non reçues |
| Autres types d’autorisation | À déterminer | Non reçus | Types, champs et modèles sont des données, ajoutés sans nouveau développement |
| Fichiers Word historiques du Drive | : | Non reçus | Indispensables au pilote de reprise ; .doc ou .docx à confirmer |

**Dans le périmètre**

- Saisie, numérotation, impression, réimpression, décision « validé / non validé » et annulation des autorisations de transport.
- Autorisations d’importation, quittances et suivi des quotas.
- Archivage dans Drive (PDF et JSON), boîte de dépôt, rapprochement entre la base et le Drive.
- Reprise de l’historique à partir des fichiers Word.
- Statistiques et exports.
- Référentiels, utilisateurs, droits et journal d’audit.

**Hors périmètre de la version 1**

- Reconnaissance optique (OCR) de documents scannés.
- Signature électronique.
- Paiement et encaissement des quittances : seuls le numéro, la date et le montant sont enregistrés.
- Application mobile native : le smartphone dépose ses fichiers dans Drive.

**Hypothèses retenues**

- H1. Un type d’autorisation est traité par un seul poste dédié (à confirmer pour la coupe et le dégagement).
- H2. Pour les transports, le dossier source (autorisation d’importation ou de prélèvement) concerne un seul type, et un transport ne mélange pas plusieurs dossiers source.
- H3. La numérotation est propre à chaque série : BN/DRF/DADRF, T/DRF/DADRF et /MERFPCCC/CAB/SG/DRF. Sa remise à zéro chaque année est paramétrable et à confirmer.
- H4. Base MySQL ; application Laravel (Blade, couches Services et Repositories).
- H5. Les documents historiques sont des fichiers Word.
- H6. Aucun outil de suivi n’existe : il n’y a pas de base antérieure à reprendre.
- H7. Drive pour ordinateur est installé sur les postes qui archivent.
- H8. Le suivi de quota ne concerne que les autorisations de transport ; il n’a pas été vu sur la coupe et le dégagement (à confirmer).
- H9. Le moteur est commun aux deux familles (numérotation, statuts, impression, archivage, statistiques) ; seuls changent les champs, le texte généré et l’option de quota.

## Profils utilisateurs et droits

Trois profils se partagent l’application ; la portée de chacun est limitée aux types de transport qui lui sont attribués, sauf pour l’administrateur et le directeur.

| Profil | Rôle | Portée |
| --- | --- | --- |
| Administrateur | Configure l’application, gère les utilisateurs, les modèles, les paramètres et les sauvegardes ; seul à supprimer un dossier établi ou à revenir sur un dossier validé | Tous les types |
| Directeur | Consulte les dossiers, les statistiques et les rapports ; ne saisit ni ne modifie rien. Son nom reste celui du signataire imprimé | Tous les types |
| Agent de saisie | Saisit, imprime, indique si le dossier a été validé, annule, traite la boîte de dépôt, reprend l’historique et rapproche le Drive | Ses types |

**Matrice des droits**

| Action | Administrateur | Directeur | Agent de saisie |
| --- | --- | --- | --- |
| Consulter autorisations, importations et quotas | Oui | Oui | Oui |
| Créer et modifier un brouillon | Oui | Non | Oui |
| Établir le document (attribuer le numéro) | Oui | Non | Oui |
| Indiquer « Dossier validé » ou « Non validé » | Oui | Non | Oui |
| Revenir sur un dossier validé | Oui | Non | Non |
| Imprimer et réimprimer | Oui | Non | Oui |
| Annuler une autorisation établie | Non | Non | Oui |
| Supprimer un dossier établi | Oui | Non | Non |
| Gérer importations et quittances | Oui | Non | Oui |
| Traiter la boîte de dépôt | Oui | Non | Oui |
| Lancer la reprise de l’historique | Oui | Non | Oui |
| Consulter ou lancer le rapprochement Drive et base | Oui | Consulter | Oui |
| Statistiques de son périmètre | Oui | Oui | Oui |
| Statistiques tous types | Oui | Oui | Non |
| Gérer opérateurs et itinéraires | Oui | Non | Oui |
| Gérer produits, types, signataires, modèles | Oui | Non | Non |
| Gérer utilisateurs et paramètres | Oui | Non | Non |
| Consulter le journal d’audit | Oui | Oui | Non |

Il n’y a pas de circuit de validation entre profils. La portée par type est portée par la table de liaison entre utilisateurs et types de transport.

## Architecture et modes de déploiement

Une seule application Laravel, pilotée par sa configuration, fonctionne sur un poste isolé, sur un serveur du réseau WiFi ou en ligne ; MySQL est la source de vérité, et Drive sert d’archive et de canal de consolidation.

**Pile technique**

- Laravel avec Blade, organisé en Services, Repositories et Policies ; MySQL ; planificateur et files d’attente Laravel (lecture de la boîte de dépôt, sauvegardes, rapprochement).
- Génération du document : modèle Word à balises rempli par PhpWord (TemplateProcessor), converti en PDF avec LibreOffice en ligne de commande. Variante : modèle Blade et DomPDF si LibreOffice n’est pas installé. Choix à confirmer.
- Lecture des fichiers Word historiques : PhpWord ou lecture directe du XML ; conversion des fichiers .doc en .docx avec LibreOffice.
- Archivage par un disque Laravel nommé `archive` : dossier local synchronisé par Drive pour ordinateur, ou API Drive avec un compte de service.

**Modes de déploiement**

| Critère | A. Poste isolé | B. Serveur sur le WiFi | C. En ligne |
| --- | --- | --- | --- |
| Où tourne l’application | Sur chaque poste (Laragon, MySQL local) | Sur une machine serveur à IP fixe | Sur un hébergement avec HTTPS |
| Base MySQL | Une par poste | Une seule | Une seule |
| Utilisateurs | Le poste dédié à son type | Tous les postes du réseau, via navigateur | Tous, de partout |
| Archive Drive | Dossier synchronisé sur le poste | Dossier synchronisé sur le serveur | API Drive (compte de service) |
| Statistiques | Type du poste, plus consolidation par import des JSON | Tous types | Tous types |
| Vérification publique par QR code | Non | Réseau local seulement | Oui |
| Prérequis | Drive pour ordinateur, onduleur, sauvegarde | IP fixe, pare-feu, serveur allumé en permanence | Internet, hébergement, politique d’hébergement des données validée |

Le passage d’un mode à l’autre ne change que la configuration, l’emplacement de la base et le disque d’archive.

**Principes d’architecture**

1. Le type de transport est une donnée : en ajouter un ne demande aucun développement.
2. La numérotation est transactionnelle : table de compteurs, verrou de ligne, index unique sur le triplet type, année, numéro.
3. Chaque enregistrement porte un UUID et le code du poste d’origine, pour fusionner plusieurs bases sans conflit.
4. Les droits sont liés au type de transport.
5. Drive n’est jamais une base de données : la base reste sur le poste ou le serveur, et Drive reçoit les PDF, les JSON et les sauvegardes.
6. Un document établi n’est jamais modifié : il est annulé, avec motif, puis remplacé si besoin.

**Organisation du Drive**

```text
Autorisations/
  <Type>/<Année>/
    <CODE>-<ANNEE>-<NNNN>.pdf
    <CODE>-<ANNEE>-<NNNN>.json
    <CODE>-<ANNEE>-<NNNN>.docx      (facultatif)
  _A_TRAITER/<Agent>/               boîte de dépôt des smartphones
  _REJETES/                         documents refusés, motif en base
  _HISTORIQUE_ORIGINAUX/            copies intactes des anciens Word
  _SAUVEGARDES/<Poste>/             exports MySQL planifiés
```

Les téléphones n’ont de droit d’édition que sur `_A_TRAITER` ; seuls les postes applicatifs écrivent ailleurs.

**Fichier JSON associé à chaque PDF (exemple)**

```json
{
  "schema": 1,
  "uuid": "0b7f5c2e-9a41-4d58-8f3a-2c6d1e9b7a10",
  "type": "TRANSPORT_PLANCHES_CHEVRONS",
  "annee": 2026,
  "numero": "0123",
  "numero_complet": "0123 BN/DRF/DADRF",
  "statut": "valide",
  "source": "application",
  "poste": "POSTE-01",
  "date_signature": "2026-11-24",
  "date_expiration": "2026-12-01",
  "importation": { "reference": "104/MERFPCCC/CAB/SG/DRF", "date": "2026-11-16", "provenance": "Ahamasu, Ghana" },
  "quittance": { "numero": "0030697", "date": "2026-11-23" },
  "operateur": "Etablissements EXEMPLE",
  "itineraire": ["Danyi", "Djodji", "Badou", "Atakpamé", "Notsé", "Kpélé", "Tsévié", "Davié", "Lomé"],
  "lignes": [
    { "produit": "PLANCHE_BB_5M", "quantite": 200 },
    { "produit": "CHEVRON_2_8_BR", "quantite": 340 },
    { "produit": "CHEVRON_2_6_BR", "quantite": 560 },
    { "produit": "MORCEAU_2_6_BR_2_2M", "quantite": 100 }
  ],
  "totaux": { "total": 13500, "deja_transporte": 12300, "acquitte": 1200, "restant": 0 },
  "sha256_pdf": "b94d27b9934d3e08a52e52d7da7dabfa..."
}
```

Les dates, le numéro et le nom de l’opérateur de cet exemple sont fictifs ; les références, les quantités et l’itinéraire reprennent le document analysé.

**Configuration par poste (fichier .env)**

| Variable | Rôle |
| --- | --- |
| `POSTE_CODE` | Identifiant du poste, copié dans chaque enregistrement |
| `APP_MODE` | `poste`, `serveur` ou `central` |
| `DB_*` | Connexion MySQL |
| `ARCHIVE_DRIVER`, `ARCHIVE_PATH` | Disque d’archive (dossier local ou API Drive) et dossier racine |
| `DOCUMENT_ENGINE` | `word` ou `blade` |
| `PUBLIC_VERIFY_ENABLED` | Active la page publique de vérification par QR code |
| `INBOX_SCAN_MINUTES` | Fréquence de lecture de la boîte de dépôt |

**Consolidation et rapprochement**

En mode poste isolé, une instance centrale (`APP_MODE=central`) parcourt les dossiers Drive, lit chaque JSON et l’importe dans sa base ; l’import est idempotent grâce à l’UUID. Le rapprochement compare, pour chaque enregistrement, le PDF, le JSON et l’empreinte SHA-256 stockée en base. Il signale un PDF manquant, un fichier modifié, un JSON orphelin ou un trou de numérotation.

**Sécurité**

- MySQL n’est pas exposé au réseau ; seul le serveur web l’est.
- `APP_DEBUG=false` en production, mots de passe forts, verrouillage après échecs de connexion.
- Droits Drive : édition limitée au dossier de dépôt pour les téléphones.
- Sauvegarde MySQL quotidienne vers Drive et test de restauration périodique.
- Journal d’audit de chaque action.

## Modèle du document imprimé

Seules les zones variables sont saisies ou calculées ; tout le reste est porté par le modèle d’impression de chaque type d’autorisation. Le premier tableau décrit le modèle 1 (transport de planches et chevrons) ; les modèles 2 à 4 sont décrits à la suite par leurs différences.

| Zone du document | Nature | Source de la donnée | Balise |
| --- | --- | --- | --- |
| En-tête : République togolaise, ministère, secrétariat général, direction, division, armoiries | Fixe | Modèle | : |
| N° \_\_\_\_\_\_ BN/DRF/DADRF | Variable | Numéro attribué à l’établissement | `numero` |
| Titre « Autorisation de transport de planches et chevrons » | Fixe par type | Type de transport | : |
| Phrase d’ouverture : quantités en lettres et en chiffres, produits, essences | Variable générée | Lignes du transport | `phrase_quantites` |
| Référence et date de l’autorisation d’importation | Variable | Autorisation d’importation | `import_reference`, `import_date` |
| Numéro et date de la quittance | Variable | Quittance | `quittance_numero`, `quittance_date` |
| Provenance (localité, pays) | Variable | Autorisation d’importation | `provenance` |
| Bénéficiaire : établissement, directeur, téléphone | Variable | Opérateur | `operateur`, `directeur`, `telephone` |
| Quantité totale, déjà transportée, acquittée, restante, avec le détail par produit | Variable calculée | Cumuls du quota | `qte_totale`, `qte_deja`, `qte_acquittee`, `qte_restante` |
| Itinéraire | Variable | Itinéraire choisi ou saisi | `itineraire` |
| Véhicule | Variable facultative | Saisie | `vehicule` |
| Paragraphes sur les taxes de péage, le suivi par la direction préfectorale et l’information du lieu de destination | Fixe, avec la préfecture de suivi à paramétrer | Type de transport et préfecture de suivi | `prefecture_suivi` |
| N.B. : photocopie interdite, validité de sept jours, contrôle des véhicules à la frontière, autorisation non cessible | Fixe, durée paramétrable | Type de transport | `validite_jours` |
| Lomé, le \_\_\_\_\_\_ | Variable | Date de signature | `date_signature` |
| Bloc signature : fonction et nom du signataire | Paramétré | Signataire en vigueur | `signataire` |
| Liste « Copie » : CAB, SG, IRF, directions régionale et préfectorale | Paramétrable | Destinataires du type | `copies` |
| Pied de page : adresse et téléphones de la direction | Fixe | Paramètres de la direction | : |
| Code QR de vérification (ajout proposé) | Variable | Jeton de vérification | `qr` |

Le modèle 2 montre que la préfecture et le secteur ODEF chargés du suivi changent d’un document à l’autre (Kpélé et Plateaux-Ouest au lieu de Wawa) : ce sont des données choisies parmi les structures de suivi (`structures_suivi`), et non du texte fixe.

**Règles de rédaction des parties générées**

- Quantités : en lettres, suivies du chiffre entre parenthèses (« deux cents (200) planches »).
- Chaque produit a un libellé long pour la phrase d’ouverture (« chevrons two by six (bois rouge) ») et un libellé court pour le détail (« chevrons 2/6 BR »).
- Dans le document analysé, l’ordre des produits diffère entre la phrase d’ouverture et le détail des quantités : chaque produit porte donc deux rangs d’affichage.
- Énumérations : virgules, puis « et » avant le dernier élément.
- Dates en toutes lettres (« 16 novembre 2026 »).
- Quantité restante nulle : affichée « 00 », comme sur le modèle.

**Exemple de rendu (extrait)**

> Une autorisation de transport de deux cents (200) planches (bois blanc), cinq cent soixante (560) chevrons two by six (bois rouge), trois cent quarante (340) chevrons two by eight (bois rouge) et cent (100) morceaux chevrons two by six (bois rouge), issus de l’exécution de l’autorisation d’importation N°104/MERFPCCC/CAB/SG/DRF du 16 novembre 2026 et la quittance N°0030697 du 23 novembre 2026, est accordée aux Etablissements EXEMPLE, dans les conditions suivantes :

- Quantité totale : 13500 produits (3400 planches BB 5m, 600 planches MBB 2,5m, 3000 chevrons 2/8 BR, 6000 chevrons 2/6 BR et 500 morceaux chevrons 2/6 BR 2,2m) ;
- Quantité déjà transportée : 12300 produits ;
- Quantité acquittée : 1200 produits (200 planches BB 5m, 340 chevrons 2/8 BR, 560 chevrons 2/6 BR et 100 morceaux chevrons 2/6 BR 2,2m) ;
- Quantité restante sur l’importation : 00.

**Impression**

Format A4 portrait. Le mode par défaut imprime le document complet à partir du modèle. Un second mode, pour du papier pré-imprimé, n’imprime que les zones variables à des positions en millimètres, avec un réglage de décalage horizontal et vertical par imprimante.

### Modèle 2. Autorisation de transport de billes de teck (série T)

Ce modèle reprend la structure du modèle 1 ; le tableau ne liste que ce qui change.

| Zone | Particularité de ce modèle | Nature |
| --- | --- | --- |
| Numéro | N° \_\_\_\_\_\_ T/DRF/DADRF : série propre aux billes de teck | Variable |
| Titre | « Autorisation de transport de billes de teck » | Fixe |
| Dossier source | Une autorisation de prélèvement (par exemple N°010/SP/MERF/SG/DRF du 07 février 2025), à la place de l’autorisation d’importation | Variable |
| Références complémentaires | Constat des produits forestiers issus de plantation, confirmation de constat, quittance : chacun avec son numéro et sa date | Variable, nombre de références variable |
| Localisation des produits | Lieu sur le territoire (localité, préfecture, région) à la place d’un pays de provenance | Variable |
| Bénéficiaire | Un particulier, éventuellement « sous couvert de » (s/c) une personne de contact, avec son téléphone | Variable |
| Produits et quantités | Billes de teck de plus de 50 cm et de moins de 50 cm ; quantité totale, déjà transportée, acquittée et « restante à acquitter », avec le détail par catégorie | Variable calculée |
| Structures de suivi | Le directeur préfectoral et le chef de secteur de l’ODEF de la zone, qui visent chaque départ | Variable |
| Obligations du bénéficiaire | Taxes de péage ; information de la direction préfectorale du lieu de destination (le nom du bénéficiaire est repris deux fois) | Fixe, nom variable |
| N.B. | Trois mentions : photocopie interdite, validité de sept jours, autorisation non cessible ; pas de contrôle à la frontière | Fixe |
| Liste « Copie » | CAB, SG, IRF (fixes) ; direction régionale, direction préfectorale et secteur ODEF de la zone (variables) | Mixte |

Les quantités du document sont cohérentes : 5072 + 2536 = 7608 pour le total ; 6120 + 350 + 1138 = 7608 ; 1122 + 16 = 1138 pour le restant.

### Modèle 3. Renouvellement d’autorisation de dégagement

Le modèle 3 appartient à la famille « coupe et dégagement » : numéro de type ministériel, en-tête sans division, suite de « Vu » puis articles numérotés. Seule la première page a été reçue.

| Zone | Contenu | Nature |
| --- | --- | --- |
| En-tête | République togolaise, ministère, Cabinet, Secrétariat général, Direction des ressources forestières | Fixe |
| Numéro | N° \_\_\_\_\_\_/MERFPCCC/CAB/SG/DRF | Variable |
| Mention manuscrite | « BN » inscrit en rouge en haut de la page ; sens à confirmer | Hors modèle |
| Titre | « Renouvellement d’autorisation de dégagement » | Fixe |
| Premier « Vu » | Demande de renouvellement : numéro et date de l’autorisation d’origine, date de la demande, demandeur, domicile, téléphone | Variable |
| « Vu » sur le décret | Décret N°2021-083/PR du 11 août 2021 portant interdiction de l’exportation des produits forestiers sous forme brute ou semi-brute | Fixe |
| « Vu » suivants | Procès-verbal de constat d’abattage, constat d’abattage, confirmation de constat : numéro, date, structure émettrice et avis | Variable, nombre et nature variables |
| Article 1 | Renouvellement de l’autorisation de dégagement de N pieds d’arbres (en lettres et en chiffres) ; essences avec leur nom scientifique ; volume total en lettres et en m³ ; superficie en lettres et en ha ; lieu (localité, lieu-dit, commune, préfecture, région) ; bénéficiaire | Variable |
| Articles suivants, signature, validité, liste « Copie » | Non reçus | À fournir |
| Pied de page | Boîte postale, téléphone, fax et e-mail de la direction (variante différente des modèles 1, 2 et 4) | Fixe |

### Modèle 4. Autorisation de coupe d’éclaircie sélective

Même famille et même en-tête que le modèle 3. Seule la première page a été reçue.

| Zone | Contenu | Nature |
| --- | --- | --- |
| Numéro | N° \_\_\_\_\_\_/MERFPCCC/CAB/SG/DRF | Variable |
| Mention manuscrite | « Teck » inscrit en rouge en haut de la page ; sens à confirmer | Hors modèle |
| Titre | « Autorisation de coupe d’éclaircie sélective » | Fixe |
| Premier « Vu » | Demande d’autorisation de coupe : date, demandeur, qualité d’exploitant, domicile (localité, préfecture, région), deux numéros de téléphone | Variable |
| « Vu » sur le décret | Même texte que le modèle 3 | Fixe |
| « Vu » suivants | Attestation de plantation privée, procès-verbal de constat d’abattage (avis du directeur préfectoral et du chef de secteur de l’ODEF), fiche d’étude sylvicole (observations et propositions), confirmation de constat conjoint (avis du directeur régional) : numéro, date, structures | Variable |
| Article 1 | Autorisation de coupe d’éclaircie sélective de N pieds de teck (nom scientifique) ; volume total ; superficie ; lieu ; bénéficiaire | Variable |
| Article 2 | Travaux à exécuter dans le strict respect de la réglementation forestière | Fixe |
| Article 3 et suivants | Texte original conférant le droit de coupe de teck à l’exclusion de toute autre essence, dans des conditions dont la suite n’a pas été reçue | Fixe, à fournir |
| Pied de page | Même pied de page que les modèles 1 et 2, avec l’e-mail de la direction en plus | Fixe |

### Ce que les quatre modèles ont en commun

| Critère | Modèle 1 : planches et chevrons | Modèle 2 : billes de teck | Modèle 3 : renouvellement de dégagement | Modèle 4 : coupe d’éclaircie |
| --- | --- | --- | --- | --- |
| Famille | Transport | Transport | Coupe et dégagement | Coupe et dégagement |
| Numérotation | n BN/DRF/DADRF | n T/DRF/DADRF | n/MERFPCCC/CAB/SG/DRF | n/MERFPCCC/CAB/SG/DRF |
| Dossier source | Autorisation d’importation | Autorisation de prélèvement | Autorisation d’origine et constats | Demande, attestation et constats |
| Suivi de quota | Oui | Oui | Non vu | Non vu |
| Quantités | Produits par essence et dimension | Billes de plus et de moins de 50 cm | Pieds, volume, superficie | Pieds, volume, superficie |
| Bénéficiaire | Établissement et son directeur | Particulier, sous couvert de | Particulier | Particulier exploitant |
| Validité de sept jours | Oui | Oui | Non vue | Non vue |
| Mention manuscrite | Aucune | Aucune | « BN » | « Teck » |

Le moteur est le même pour les quatre modèles : numérotation, statuts, impression, archivage, statistiques. Ce qui varie, ce sont les champs, le texte généré et l’option de suivi de quota : chaque type d’autorisation porte sa définition de champs, son modèle d’impression et ses options.

## Règles de gestion

Vingt règles encadrent la numérotation, les quotas, le cycle de vie des autorisations, l’archivage et les statistiques.

| Réf. | Règle | Détail |
| --- | --- | --- |
| RG01 | Numérotation | Le numéro est attribué à l’établissement, jamais en brouillon. Il est unique par type et par année : compteur suivi du suffixe du type (par exemple « 0123 BN/DRF/DADRF », format à confirmer). La remise à zéro annuelle est un paramètre du type. |
| RG02 | Compteur | Incrémenté dans la même transaction que l’établissement, avec verrou de ligne sur la table des compteurs ; index unique sur type, année et numéro. |
| RG03 | Rattachement | Un transport est lié à une seule autorisation d’importation et à une seule quittance, du même type et du même opérateur. |
| RG04 | Quota par produit | Pour chaque produit, la quantité du transport ne dépasse pas le total autorisé moins les quantités des transports établis précédents, hors dossiers « non validés ». Sinon, l’établissement est refusé. |
| RG05 | Cumuls | Total = quantités autorisées de l’importation ; déjà transportée = transports établis avant celui-ci, hors « non validés » ; acquittée = quantités de ce transport ; restante = total − déjà transportée − acquittée. Les valeurs sont figées sur le transport à l’établissement. |
| RG06 | Ordre des transports | « Avant » se décide par la date et l’heure d’établissement, dans la même importation. |
| RG07 | Statuts | Brouillon, établie, imprimée, annulée. L’agent établit et imprime lui-même : pas de soumission, de vérification ni de validation par un autre profil. |
| RG08 | Immutabilité | Un transport établi n’est plus modifiable ; une correction passe par l’annulation puis un nouveau transport. |
| RG09 | Annulation | Réservée à l’agent de saisie, motif obligatoire. Le quota est libéré, le numéro est conservé et marqué annulé (jamais réattribué), le JSON archivé porte le statut annulé. |
| RG10 | Validité | Date d’expiration = date de signature + durée du type (7 jours sur le modèle analysé). Un document expiré est signalé. |
| RG11 | Impression | Le PDF est généré à l’établissement. Chaque impression et réimpression est comptée et tracée, et reproduit le document à l’identique. |
| RG12 | Lettres et formats | Quantités en lettres françaises avec le chiffre entre parenthèses ; « 00 » pour une quantité restante nulle ; dates en toutes lettres. |
| RG13 | Archivage | À l’établissement : PDF, JSON et empreinte SHA-256. Si Drive est indisponible, l’archivage est mis en file d’attente et réessayé ; son état est visible. |
| RG14 | Boîte de dépôt | Formats acceptés : PDF, JPG, PNG, avec taille maximale. Doublon détecté par empreinte. Traitement en pièce jointe ou en régularisation, ou rejet avec motif. |
| RG15 | Régularisation | Pour un document déjà numéroté : unicité du numéro contrôlée, compteur ajusté à la plus grande valeur entre le compteur courant et le numéro saisi, source marquée « régularisé ». |
| RG16 | Reprise de l’historique | Lecture non destructive ; copie avant tout déplacement ; idempotence par empreinte ; traitement chronologique ; documents incohérents envoyés en vérification ; lot annulable. |
| RG17 | Statistiques | Comptent les seuls dossiers déclarés validés (saisis ou repris) ; excluent brouillons, annulés, supprimés, « non validés » et sans décision ; distinguent la source (application, importé, régularisé). |
| RG18 | Alertes de quota | Une importation dont le restant passe sous un seuil paramétrable apparaît en alerte ; elle est soldée quand le restant est nul pour tous les produits. |
| RG19 | Droits | La portée dépend des types attribués à l’utilisateur ; les actions suivent la matrice des profils. |
| RG20 | Audit | Création, modification, établissement, décision, annulation, suppression, impression, import et connexion sont journalisés : qui, quand, quoi, valeurs avant et après. |

**Précisions issues des modèles 2 à 4**

Ces règles complètent ou remplacent RG01, RG03 et RG04.

- RG01 précisée. La série du numéro dépend du type : BN/DRF/DADRF (planches et chevrons), T/DRF/DADRF (billes de teck), /MERFPCCC/CAB/SG/DRF (coupe et dégagement). Chaque série a son compteur par année.
- RG03 et RG04 généralisées. L’« autorisation d’importation » se lit « dossier source » : importation ou prélèvement. Le contrôle de quota s’applique aux types qui l’activent, par produit ou par catégorie (par exemple billes de plus et de moins de 50 cm).
- RG21. Références documentaires : un document porte un nombre variable de références (demande, constat, confirmation de constat, attestation, procès-verbal, fiche d’étude, quittance), chacune avec sa nature, son numéro, sa date, sa structure émettrice et son avis ; les « Vu » sont générés dans l’ordre saisi.
- RG22. Structures de suivi et de copie : choisies selon la zone (direction régionale, direction préfectorale, secteur ODEF) ; la liste « Copie » réunit les destinataires fixes du type et ces structures.
- RG23. Renouvellement : rattaché à l’autorisation d’origine (numéro et date) ; la chaîne d’origine et de renouvellements reste consultable.
- RG24. Nombres en lettres : entiers, décimaux (« six virgule sept cent quarante-cinq (6,745) m³ ») et superficies (« cinq (05) ha »), avec le chiffre entre parenthèses.
- RG25. Bénéficiaire : établissement avec son directeur, ou particulier avec domicile, plusieurs numéros de téléphone et, au besoin, une personne de contact « sous couvert de ».
- RG26. Décision : une fois le dossier établi, l’agent indique « Dossier validé » ou « Non validé » (« Enregistrer et valider » fait tout en une fois). Sans décision, le dossier n’est pas compté mais sa quantité reste réservée ; « Non validé » la libère et reste corrigeable ; « Validé » ne peut être repris que par l’administrateur. Pour un lot repris, le choix peut être fait pour l’ensemble du lot.
- RG27. Suppression : un brouillon peut être abandonné par qui le saisit ; un dossier établi n’est supprimé que par l’administrateur, avec motif. Il sort des listes et des statistiques, ses quantités reviennent en stock, son numéro n’est pas réattribué et le JSON archivé le signale supprimé.
- RG26. Classement : la mention manuscrite « BN » ou « Teck » des modèles 3 et 4 devient un champ de classement, qui peut déterminer le dossier d’archivage (à confirmer).

## Modèle de données

Le schéma compte 31 tables applicatives (26 décrites dans les groupes ci-dessous, 5 ajoutées en fin de section) en cinq groupes, auxquelles s’ajoutent les tables du paquet de rôles et celles du socle Laravel (migrations, sessions, files d’attente, cache). Les statuts sont des chaînes de caractères gérées par des énumérations PHP ; toutes les tables portent `created_at` et `updated_at`.

**Groupe 1. Sécurité et paramétrage**

| Table | Colonnes principales | Contraintes et index |
| --- | --- | --- |
| `postes` | id, code, nom, batiment, actif | code unique |
| `types_transport` | id, code, libelle, suffixe\_numero, longueur\_numero, remise\_zero\_annuelle, validite\_jours, modele\_document, poste\_id (nullable), actif | code unique |
| `users` | id, name, email, password, actif, dernier\_acces\_le ; rôles via le paquet de rôles | email unique |
| `type_transport_user` | user\_id, type\_transport\_id | clé primaire composite |
| `parametres` | id, cle, valeur, groupe (ville, adresse de la direction, seuil d’alerte de quota, dossier Drive) | cle unique |
| `signataires` | id, civilite, nom, grade, fonction, image\_signature (nullable), date\_debut, date\_fin (nullable), actif | index sur actif |
| `prefectures_suivi` | id, nom, intitule\_directeur, poste\_frontalier (nullable), actif |  |
| `destinataires_copie` | id, type\_transport\_id, libelle, ordre | index (type\_transport\_id, ordre) |

**Groupe 2. Référentiels**

| Table | Colonnes principales | Contraintes et index |
| --- | --- | --- |
| `operateurs` | id, uuid, raison\_sociale, civilite\_directeur, nom\_directeur, telephone, adresse (nullable), email (nullable), actif | uuid unique ; index sur raison\_sociale |
| `produits` | id, code, designation\_longue, libelle\_court, essence, unite, ordre\_phrase, ordre\_detail, actif | code unique |
| `produit_type_transport` | produit\_id, type\_transport\_id | clé primaire composite |
| `itineraires` | id, libelle, type\_transport\_id (nullable), texte\_complet, actif |  |
| `etapes_itineraire` | id, itineraire\_id, ordre, localite | unique (itineraire\_id, ordre) |

**Groupe 3. Opérations**

| Table | Colonnes principales | Contraintes et index |
| --- | --- | --- |
| `autorisations_importation` | id, uuid, type\_transport\_id, operateur\_id, reference, date\_autorisation, provenance\_localite, provenance\_pays, statut (ouverte, soldee, annulee), source, verifie, poste\_id, observations, created\_by, suppression logique | reference unique ; index (type\_transport\_id, statut) |
| `lignes_importation` | id, autorisation\_importation\_id, produit\_id, quantite\_autorisee | unique (autorisation\_importation\_id, produit\_id) |
| `quittances` | id, uuid, autorisation\_importation\_id, numero, date\_quittance, montant (nullable), observations | numero unique |
| `transports` | id, uuid, type\_transport\_id, annee, numero\_seq (nullable avant établissement), numero\_complet (nullable), autorisation\_importation\_id, quittance\_id, operateur\_id, itineraire\_id (nullable), itineraire\_texte, vehicule (nullable), prefecture\_suivi\_id (nullable), signataire\_id (nullable), statut, dossier\_valide (oui, non, en attente), date\_signature, date\_expiration, valide\_par, valide\_le, nb\_impressions, derniere\_impression\_le, motif\_annulation, annule\_par, annule\_le, source, verifie, poste\_id, chemin\_archive, sha256\_pdf, created\_by, suppression logique | unique (type\_transport\_id, annee, numero\_seq) ; numero\_complet unique ; index (autorisation\_importation\_id, statut) |
| `lignes_transport` | id, transport\_id, produit\_id, quantite, total\_autorise, deja\_transporte, restant (les trois derniers sont l’instantané figé à l’établissement) | unique (transport\_id, produit\_id) |
| `compteurs_numero` | id, type\_transport\_id, annee, dernier\_numero | unique (type\_transport\_id, annee) |

**Groupe 4. Documents et flux Drive**

| Table | Colonnes principales | Contraintes et index |
| --- | --- | --- |
| `fichiers_archive` | id, uuid, objet\_type, objet\_id (relation polymorphe), nature (pdf, json, docx, piece\_jointe, scan), chemin, drive\_file\_id (nullable), sha256, taille | index (objet\_type, objet\_id) ; index sha256 |
| `documents_entrants` | id, uuid, nom\_fichier, extension, chemin\_source, drive\_file\_id (nullable), deposant (nullable), sha256, taille, depose\_le, statut (nouveau, en\_traitement, valide, rejete, doublon), type\_transport\_id (nullable), cas (piece\_jointe, regularisation), objet\_type et objet\_id (nullable), motif\_rejet, traite\_par, traite\_le | index sha256 ; index statut |
| `lots_import` | id, uuid, dossier\_source, lance\_par, debut\_le, fin\_le, statut, total\_fichiers, total\_valides, total\_a\_verifier, total\_rejetes, dossier\_valide (choix pour le lot), notes |  |
| `elements_import` | id, lot\_id, chemin, nom\_fichier, extension, sha256, statut (a\_analyser, analyse, a\_verifier, valide, rejete, doublon, erreur), type\_detecte, donnees\_extraites (JSON), anomalies (JSON), score\_confiance, transport\_id (nullable), verifie\_par, verifie\_le, message\_erreur | unique (lot\_id, sha256) ; index (lot\_id, statut) |
| `executions_consolidation` | id, poste\_code (nullable), dossier, debut\_le, fin\_le, fichiers\_lus, importes, ignores, erreurs |  |
| `anomalies_rapprochement` | id, type (pdf\_manquant, empreinte\_differente, json\_orphelin, trou\_numerotation, doublon\_numero), transport\_id (nullable), chemin (nullable), detectee\_le, resolue\_le, resolue\_par, commentaire | index (type, resolue\_le) |

**Groupe 5. Traçabilité**

| Table | Colonnes principales | Contraintes et index |
| --- | --- | --- |
| `journal_audit` | id, user\_id (nullable), poste\_code, action, objet\_type, objet\_id, avant (JSON), apres (JSON), ip (nullable), created\_at | index (objet\_type, objet\_id) ; index created\_at |

**Relations principales**

- Un type de transport a plusieurs autorisations d’importation, transports, destinataires de copie et un compteur par année.
- Un opérateur a plusieurs autorisations d’importation et plusieurs transports.
- Une autorisation d’importation a plusieurs lignes (une par produit), plusieurs quittances et plusieurs transports.
- Un transport a plusieurs lignes et une seule quittance ; il reprend l’opérateur de son autorisation d’importation.
- Produits et types de transport sont reliés en plusieurs-à-plusieurs ; un itinéraire a plusieurs étapes ordonnées.
- Les fichiers d’archive se rattachent à un transport, une autorisation d’importation ou un document entrant par une relation polymorphe.

**Vues SQL pour les statistiques**

- `v_solde_importation` : par autorisation d’importation et par produit, quantité autorisée, quantité transportée (transports établis, hors « non validés ») et restant.
- `v_transports_mensuels` : par type, année, mois, produit et opérateur, nombre d’autorisations et quantités.

**Évolutions du schéma issues des modèles 2 à 4**

L’application n’étant pas encore développée, ces évolutions sont à intégrer directement dans les migrations initiales.

| Table | Évolution |
| --- | --- |
| `types_transport` | Devient `types_autorisation` ; colonnes ajoutées : famille (transport ou coupe), serie\_numero, suivi\_quota (booléen), schema\_champs (JSON des champs du type), classement (BN, Teck, nullable) |
| `autorisations_importation` | Devient `autorisations_source` ; colonne nature\_source (importation ou prélèvement) ; provenance\_prefecture et provenance\_region ajoutées ; provenance\_pays devient facultative |
| `lignes_importation` | Devient `lignes_source` |
| `operateurs` | Colonnes ajoutées : type\_personne (établissement ou particulier), qualite (par exemple exploitant), domicile, telephone\_2, sous\_couvert\_de |
| `prefectures_suivi` | Remplacée par `structures_suivi` : id, nature (direction\_regionale, direction\_prefectorale, secteur\_odef), code\_court, intitule, region, prefecture, actif |
| `structures_document` (nouvelle) | objet\_type, objet\_id, structure\_id, role (suivi ou copie), ordre |
| `references_documentaires` (nouvelle) | id, objet\_type, objet\_id, nature (demande, decret, autorisation\_origine, autorisation\_prelevement, constat, confirmation\_constat, proces\_verbal, attestation\_plantation, fiche\_etude\_sylvicole, quittance), numero, date\_reference, structure\_emettrice\_id (nullable), avis, ordre |
| `essences` (nouvelle) | id, nom\_commun, nom\_scientifique, actif |
| `autorisations_coupe` (nouvelle) | id, uuid, type\_autorisation\_id, annee, numero\_seq, numero\_complet, statut, beneficiaire\_id, autorisation\_origine\_id (nullable, pour un renouvellement), nb\_pieds, volume\_m3, superficie\_ha, lieu\_dit, commune, prefecture, region, plantation\_privee, donnees (JSON des champs propres au type), et les colonnes de cycle de vie communes avec les transports |
| `lignes_essences` (nouvelle) | id, autorisation\_coupe\_id, essence\_id, nb\_pieds (nullable), volume\_m3 (nullable) |
| `v_transports_mensuels` | Complétée par une vue `v_autorisations_mensuelles` qui couvre les deux familles |

Les colonnes de cycle de vie (statut, numéro, signature, annulation, impressions, archivage) sont partagées par `transports` et `autorisations_coupe` : même trait Eloquent, mêmes services de numérotation, d’archivage et d’impression.

## Menus, sous-menus et écrans

L’application s’organise en huit menus ; pour chaque sous-menu, le tableau précise les informations affichées, les actions attendues et les profils concernés. Un espace « Mon compte » (mot de passe, déconnexion) est commun à tous les utilisateurs.

**Arborescence proposée**

1. Tableau de bord
   - Vue d’ensemble
2. Autorisations de transport
   - Liste et recherche
   - Nouvelle autorisation
   - Aperçu et impression
   - Annulations
3. Importations et quittances
   - Autorisations d’importation
   - Fiche d’importation (création et modification)
   - Suivi des quotas
   - Quittances
4. Documents et Drive
   - Boîte de dépôt
   - Archives
   - Rapprochement
5. Reprise de l’historique
   - Nouveau lot
   - Suivi des lots
   - Vérification des documents
   - Rapport de migration
6. Statistiques
   - Tableau de bord statistique
   - Rapports détaillés
   - Alertes de quota
   - Registre et exports
   - Consolidation multi-postes
7. Référentiels
   - Opérateurs
   - Produits
   - Itinéraires
   - Types d’autorisation (ex. types de transport)
   - Signataires et copies
   - Structures de suivi (ex. préfectures de suivi)
   - Essences
8. Administration
   - Utilisateurs et rôles
   - Modèles de documents
   - Paramètres
   - Journal d’audit
   - Sauvegardes et état du système
9. Autorisations de coupe et de dégagement
   - Liste et recherche
   - Nouvelle autorisation
   - Renouvellements

### Menu 1. Tableau de bord

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Vue d’ensemble | Compteurs du périmètre de l’utilisateur : brouillons, en attente de décision, validées, annulées (jour et mois) ; documents en attente dans la boîte de dépôt ; importations proches de l’épuisement ; dernières autorisations émises (numéro, opérateur, statut) ; autorisations expirant sous deux jours ; état de l’archivage Drive (dernier dépôt, file en attente) ; anomalies de rapprochement non résolues | Ouvrir un dossier depuis une ligne ; créer une nouvelle autorisation (raccourci) ; actualiser la boîte de dépôt ; filtrer par période et par type | Tous |

### Menu 2. Autorisations de transport

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Liste et recherche | Tableau : numéro complet, type, date de signature, opérateur, référence d’importation, résumé des produits, statut, date d’expiration, source ; filtres : type, année, statut, opérateur, période, numéro, importation, source ; compteurs par statut | Ouvrir une autorisation ; en créer une ; trier et filtrer ; exporter la liste en Excel ; dupliquer en brouillon ; imprimer ou réimprimer ; annuler (selon les droits) | Tous (lecture), agent, chef (actions) |
| Nouvelle autorisation | Assistant en cinq étapes. 1. Type (présélectionné sur le poste) et autorisation d’importation ouverte de l’opérateur, avec sa jauge. 2. Quittance : choix d’une quittance existante ou création (numéro, date, montant). 3. Produits et quantités : une ligne par produit de l’importation avec autorisé, déjà transporté, restant et quantité à saisir ; contrôle immédiat du dépassement ; total par ligne. 4. Itinéraire (modèle modifiable), véhicule facultatif, préfecture de suivi. 5. Récapitulatif : texte de la phrase d’ouverture généré, cumuls calculés, aperçu, liste des erreurs bloquantes | Enregistrer en brouillon ; revenir à l’étape précédente ; soumettre à vérification (ou valider directement si un seul niveau) ; abandonner la saisie | Agent, chef |
| Aperçu et impression | Aperçu du PDF archivé ; numéro, date de signature, date d’expiration ; nombre d’impressions et date de la dernière ; état de l’archivage Drive ; code QR | Imprimer ; télécharger le PDF ou le Word ; réimprimer (compteur incrémenté) ; relancer l’archivage en cas d’échec ; en mode papier pré-imprimé, régler le décalage | Agent, chef, administrateur |
| Annulations | Liste des autorisations annulées : numéro, motif, auteur, date, quantités rendues au quota | Annuler une autorisation établie (motif obligatoire, confirmation) ; consulter le détail ; créer un nouveau transport à partir d’une autorisation annulée | Agent de saisie (annuler), lecture pour les autres |

### Menu 3. Importations et quittances

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Autorisations d’importation | Liste : référence, date, opérateur, provenance, type, total autorisé, transporté, restant, statut (ouverte, soldée, annulée), source, nombre de transports ; filtres par type, opérateur, statut et période | Ouvrir la fiche ; créer une importation ; filtrer ; exporter ; marquer une importation annulée (motif) | Agent, chef (actions), tous (lecture) |
| Fiche d’importation | Référence, date, opérateur (avec création rapide), provenance (localité, pays), type de transport, lignes (produit, quantité autorisée), pièces jointes (scan de l’autorisation), observations, transports rattachés | Enregistrer ; ajouter ou supprimer une ligne de produit ; joindre une pièce ; modifier une quantité autorisée avec motif, sans passer sous la quantité déjà transportée | Agent, chef |
| Suivi des quotas | Pour chaque importation ouverte : jauge par produit (autorisé, transporté, restant, pourcentage) ; liste des transports de l’importation (numéro, date, quantités, statut) ; seuil d’alerte | Filtrer (opérateur, type, restant sous le seuil) ; ouvrir un transport ; créer un transport pour l’importation ; exporter le relevé de quota en PDF ou Excel | Tous |
| Quittances | Numéro, date, montant, importation, transport lié ou « non utilisée », pièce jointe | Créer ou modifier une quittance non utilisée ; joindre le scan ; rechercher par numéro ; consulter les quittances déjà utilisées | Agent, chef |

### Menu 4. Documents et Drive

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Boîte de dépôt | Documents déposés dans `_A_TRAITER` : nom, aperçu, déposant (sous-dossier), date de dépôt, taille, statut (nouveau, en traitement, validé, rejeté, doublon), doublon éventuel signalé ; compteur de documents en attente | Actualiser (au lancement, au clic et à intervalle régulier) ; ouvrir l’aperçu ; traiter selon le cas : rattacher comme pièce jointe à une importation ou à un transport, ou régulariser une autorisation déjà numérotée (type, numéro, date, opérateur, importation, quittance, lignes, avec contrôles) ; valider (le fichier est renommé, rangé avec son JSON, les statistiques sont mises à jour) ; rejeter avec motif ; marquer doublon | Agent, chef, archives |
| Archives | Explorateur par type et par année : fichiers PDF et JSON, état de synchronisation, empreinte ; recherche par numéro | Ouvrir ou télécharger ; copier le lien Drive ; relancer l’archivage d’un dossier ; vérifier l’empreinte d’un fichier | Tous (lecture), archives et administrateur (relance) |
| Rapprochement | Anomalies : type (PDF manquant, empreinte différente, JSON orphelin, trou de numérotation, doublon de numéro), enregistrement, chemin, date de détection, statut ; date du dernier passage | Lancer un rapprochement ; résoudre avec commentaire (PDF régénéré, fichier restauré, JSON recréé) ; ignorer avec motif ; exporter | Archives, administrateur ; directeur en lecture |

### Menu 5. Reprise de l’historique

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Nouveau lot | Choix du dossier source dans l’arborescence Drive ; options : copier sans déplacer (par défaut), période, type probable ; nombre de fichiers trouvés par extension (.doc, .docx, autres) ; confirmation qu’une sauvegarde du Drive existe | Lancer l’inventaire ; lancer le pilote sur un échantillon ; lancer l’analyse complète en tâche de fond | Archives, administrateur |
| Suivi des lots | Liste des lots : date, source, total de fichiers, validés, à vérifier, rejetés, en erreur ; progression | Ouvrir un lot ; déclarer tout le lot validé ou non validé ; relancer l’analyse des fichiers en erreur ; annuler un lot (supprime les enregistrements créés par ce lot et laisse les originaux) ; exporter le rapport | Archives, administrateur |
| Vérification des documents | Deux volets : à gauche le document (Word converti en PDF), à droite les champs lus (type, numéro, date, opérateur, importation, quittance, itinéraire, lignes) ; indicateurs : cohérence des sommes, numéro déjà existant, doublon, score de confiance ; filtres par statut, score et anomalie | Corriger un champ ; indiquer si le dossier a été validé ; reprendre (création des enregistrements, rangement, JSON) ; rejeter avec motif ; marquer doublon et choisir la version retenue ; passer au document suivant | Archives, chef |
| Rapport de migration | Synthèse par année et par type : fichiers lus, validés, rejetés, doublons, anomalies ; trous de numérotation ; compteurs repositionnés ; quotas reconstitués | Exporter en PDF ou Excel ; recalculer cumuls et compteurs ; clôturer la migration | Archives, administrateur ; directeur en lecture |

### Menu 6. Statistiques

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Tableau de bord statistique | Sur la période choisie : nombre d’autorisations validées, quantités par produit, évolution par mois, opérateurs les plus actifs, itinéraires les plus utilisés, répartition par source (application, importé, régularisé) | Filtrer (période, type, opérateur, produit, source) ; passer d’un indicateur à la liste détaillée ; comparer deux périodes ; actualiser | Tous, dans leur portée |
| Rapports détaillés | Rapports prédéfinis : volumes par produit, activité par opérateur, itinéraires, transports par mois, autorisations annulées, documents expirés, délais d’émission | Choisir et paramétrer un rapport ; l’afficher ; l’exporter en Excel ou PDF ; enregistrer un jeu de filtres | Chef, directeur, administrateur, consultant |
| Alertes de quota | Importations dont le restant est sous le seuil ou récemment soldées, produit par produit | Ouvrir l’importation ; exporter ; régler le seuil (dans les paramètres) | Chef, directeur, agent |
| Registre et exports | Registre des autorisations par type et par année (numéro, date, opérateur, produits, statut) ; liste des exports récents | Exporter le registre en Excel ou CSV ; exporter les JSON consolidés ; imprimer le registre | Chef, directeur, administrateur, archives |
| Consolidation multi-postes | Mode central : dossiers Drive configurés, exécutions passées (fichiers lus, importés, ignorés, en erreur) | Lancer ou planifier la consolidation ; ajouter un dossier ; consulter les erreurs ; relancer les fichiers en erreur | Administrateur, archives |

### Menu 7. Référentiels

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Opérateurs | Liste : raison sociale, directeur, téléphone, nombre d’importations, actif ; fiche d’un opérateur | Créer ; modifier ; désactiver ; fusionner deux doublons ; rechercher | Agent, chef, administrateur |
| Produits | Code, désignation longue, libellé court, essence, unité, rangs d’affichage (phrase d’ouverture et détail), types associés, actif | Créer ; modifier ; désactiver ; associer à des types ; réordonner l’affichage | Administrateur |
| Itinéraires | Libellé, étapes ordonnées, type associé, actif | Créer ; modifier les étapes (ordre par glisser-déposer) ; dupliquer ; désactiver | Agent, chef, administrateur |
| Types de transport | Code, libellé, suffixe du numéro, longueur, remise à zéro annuelle, validité en jours, modèle de document, poste, produits associés ; compteurs par année | Créer ; modifier les paramètres (un changement de suffixe ne s’applique qu’aux prochains numéros) ; associer les produits ; activer ou désactiver | Administrateur |
| Signataires et copies | Signataires (nom, grade, fonction, période, actif) ; liste de copie de chaque type | Créer un signataire ; désigner le signataire en vigueur ; clôturer une période ; ajouter et ordonner les destinataires de copie | Administrateur |
| Préfectures de suivi | Nom, intitulé du directeur, poste frontalier | Créer ; modifier ; désactiver ; définir la préfecture par défaut d’un type | Administrateur |

### Menu 8. Administration

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Utilisateurs et rôles | Nom, e-mail, rôle, types attribués, dernier accès, actif | Créer ; modifier ; attribuer un rôle et des types ; réinitialiser le mot de passe ; désactiver ou verrouiller | Administrateur |
| Modèles de documents | Modèle de chaque type (fichier Word ou Blade, version, date), balises disponibles, aperçu avec des données d’essai | Téléverser un nouveau modèle ; contrôler les balises manquantes ; imprimer une page d’essai ; activer une version ; revenir à la précédente ; régler le décalage du mode papier pré-imprimé | Administrateur |
| Paramètres | Poste (code, mode) ; Drive (dossier racine, mode API) ; numérotation ; validité ; seuil d’alerte de quota ; fréquence de lecture de la boîte de dépôt ; informations de la direction (en-tête, adresse, ville) | Modifier ; tester la connexion Drive ; tester l’écriture dans le dossier d’archive ; enregistrer | Administrateur |
| Journal d’audit | Date, utilisateur, poste, action, objet, valeurs avant et après | Filtrer par période, utilisateur, action et objet ; ouvrir l’objet ; exporter (lecture seule) | Administrateur, directeur |
| Sauvegardes et état du système | Dernière sauvegarde MySQL (date, taille, destination Drive) ; espace disque ; version de l’application ; dernières exécutions des tâches planifiées ; file d’archivage en attente ; date du dernier test de restauration | Lancer une sauvegarde ; relancer la file d’archivage ; télécharger une sauvegarde ; consigner un test de restauration | Administrateur |

### Menu 9. Autorisations de coupe et de dégagement

Les écrans « Aperçu et impression » et « Annulations » du menu 2 s’appliquent aussi à cette famille ; un filtre « famille » les sépare.

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Liste et recherche | Numéro complet, type, date de signature, bénéficiaire, essences (résumé), nombre de pieds, volume, superficie, préfecture, statut, source, classement ; filtres par type, année, statut, bénéficiaire, préfecture et période | Ouvrir ; créer ; filtrer ; exporter en Excel ; renouveler ; imprimer ou réimprimer | Tous (lecture), agent, chef (actions) |
| Nouvelle autorisation | Assistant en cinq étapes. 1. Type (coupe d’éclaircie sélective, renouvellement de dégagement, autres) et classement. 2. Bénéficiaire : particulier ou établissement, domicile, téléphones. 3. Références « Vu » : liste ordonnée (demande, attestation, procès-verbal, fiche d’étude, constat, confirmation) avec nature, numéro, date, structure émettrice et avis ; le décret fixe s’affiche en rappel. 4. Objet : essences, nombre de pieds, volume (m³), superficie (ha), lieu-dit, commune, préfecture, région. 5. Récapitulatif : texte généré (nombres en lettres), aperçu, erreurs bloquantes | Enregistrer en brouillon ; ajouter, réordonner ou supprimer une référence ; soumettre à vérification ; abandonner la saisie | Agent, chef |
| Renouvellements | Autorisations d’origine renouvelables (numéro, date, bénéficiaire, statut) ; chaîne d’origine et de renouvellements | Créer un renouvellement pré-rempli à partir de l’autorisation d’origine ; consulter la chaîne | Agent, chef |

**Compléments au menu 7 (Référentiels)**

| Sous-menu | Informations affichées | Actions attendues | Profils |
| --- | --- | --- | --- |
| Types d’autorisation (ex. types de transport) | Code, libellé, famille, série du numéro, suivi de quota, validité, modèle de document, définition des champs | Créer ; modifier ; activer ou désactiver | Administrateur |
| Structures de suivi (ex. préfectures de suivi) | Nature (direction régionale, direction préfectorale, secteur ODEF), code court, intitulé, région, préfecture | Créer ; modifier ; désactiver ; définir la structure par défaut d’une zone | Administrateur |
| Essences | Nom commun, nom scientifique, actif | Créer ; modifier ; désactiver | Administrateur |
| Opérateurs (complément) | Type de personne (établissement ou particulier), domicile, téléphones, personne de contact « sous couvert de » | Renseigner ces champs à la création et à la modification | Agent, chef, administrateur |

Dans le menu 3, le mot « importation » se lit « dossier source » : importation, prélèvement ou tout autre dossier qui fonde une autorisation de transport.

## Migrations

Les migrations Laravel créent les tables dans un ordre qui respecte les clés étrangères ; la reprise de l’historique s’exécute ensuite par lots vérifiables et annulables, et le passage d’un mode de déploiement à l’autre repose sur les UUID et l’unicité des numéros.

**A. Migrations Laravel (ordre d’exécution)**

| N° | Fichier (préfixe de date omis) | Contenu | Dépend de |
| --- | --- | --- | --- |
| 01 | `create_postes_table` | Postes | : |
| 02 | `create_types_transport_table` | Types de transport | 01 |
| 03 | `add_actif_et_dernier_acces_to_users_table` | Colonnes ajoutées à `users` | : |
| 04 | `create_permission_tables` | Tables du paquet de rôles | 03 |
| 05 | `create_type_transport_user_table` | Portée des utilisateurs par type | 02, 03 |
| 06 | `create_parametres_table` | Paramètres clé et valeur | : |
| 07 | `create_signataires_table` | Signataires | : |
| 08 | `create_prefectures_suivi_table` | Préfectures de suivi | : |
| 09 | `create_destinataires_copie_table` | Listes de copie | 02 |
| 10 | `create_operateurs_table` | Opérateurs | : |
| 11 | `create_produits_table` | Produits | : |
| 12 | `create_produit_type_transport_table` | Liaison produits et types | 02, 11 |
| 13 | `create_itineraires_table` | Itinéraires | 02 |
| 14 | `create_etapes_itineraire_table` | Étapes d’itinéraire | 13 |
| 15 | `create_autorisations_importation_table` | Autorisations d’importation | 01, 02, 10 |
| 16 | `create_lignes_importation_table` | Lignes d’importation | 11, 15 |
| 17 | `create_quittances_table` | Quittances | 15 |
| 18 | `create_transports_table` | Transports | 01, 02, 07, 08, 10, 13, 15, 17 |
| 19 | `create_lignes_transport_table` | Lignes de transport | 11, 18 |
| 20 | `create_compteurs_numero_table` | Compteurs de numérotation | 02 |
| 21 | `create_fichiers_archive_table` | Fichiers archivés | : |
| 22 | `create_documents_entrants_table` | Boîte de dépôt | 02 |
| 23 | `create_lots_import_table` | Lots de reprise | 03 |
| 24 | `create_elements_import_table` | Éléments de reprise | 18, 23 |
| 25 | `create_executions_consolidation_table` | Exécutions de consolidation | : |
| 26 | `create_anomalies_rapprochement_table` | Anomalies de rapprochement | 18 |
| 27 | `create_journal_audit_table` | Journal d’audit | 03 |
| 28 | `create_vues_statistiques` | Vues `v_solde_importation` et `v_transports_mensuels` | 15 à 19 |

**Migrations complémentaires issues des modèles 2 à 4**

L’application n’étant pas encore développée, ces évolutions s’intègrent directement dans les migrations initiales ; elles sont listées ici pour mémoire.

- 02 : `types_autorisation` avec famille, série du numéro, option de quota, définition des champs et classement.
- 08 : `structures_suivi` à la place de `prefectures_suivi`.
- 10 : colonnes ajoutées aux opérateurs (type de personne, domicile, second téléphone, sous couvert de).
- 15 et 16 : `autorisations_source` (nature, provenance par préfecture et région) et `lignes_source`.
- Nouvelles, à insérer après la migration 19 : `structures_document`, `references_documentaires`, `essences`, `autorisations_coupe`, `lignes_essences`.
- 28 : vues statistiques étendues aux deux familles (`v_autorisations_mensuelles`).

**Conventions de migration**

- Moteur InnoDB (transactions et verrous), jeu de caractères utf8mb4.
- Quantités en entier non signé ; UUID uniques ; JSON pour les données extraites et le journal ; statuts en chaîne courte indexée.
- Clés étrangères métier en suppression restreinte ; cascade uniquement pour les lignes d’un brouillon.
- Suppression logique sur importations et transports ; aucun transport établi n’est supprimé physiquement.

**Exemple : compteur et numérotation transactionnelle**

```php
Schema::create('compteurs_numero', function (Blueprint $table) {
    $table->id();
    $table->foreignId('type_transport_id')->constrained('types_transport')->restrictOnDelete();
    $table->unsignedSmallInteger('annee');
    $table->unsignedInteger('dernier_numero')->default(0);
    $table->timestamps();
    $table->unique(['type_transport_id', 'annee']);
});

// NumberingService : attribution du numéro à l’établissement
DB::transaction(function () use ($transport, $annee) {
    CompteurNumero::firstOrCreate([
        'type_transport_id' => $transport->type_transport_id,
        'annee' => $annee,
    ]);
    $compteur = CompteurNumero::where('type_transport_id', $transport->type_transport_id)
        ->where('annee', $annee)
        ->lockForUpdate()
        ->first();
    $compteur->increment('dernier_numero');
    $transport->update([
        'annee' => $annee,
        'numero_seq' => $compteur->dernier_numero,
        'statut' => 'valide',
    ]);
});
```

**Jeux de données initiaux (seeders)**

- Les six rôles et un compte administrateur initial.
- Paramètres par défaut : ville, adresse de la direction, validité de 7 jours, seuil d’alerte de quota, fréquence de lecture de la boîte de dépôt.
- Les cinq produits du modèle analysé : planche bois blanc 5 m, planche MBB 2,5 m, chevron 2/8 bois rouge, chevron 2/6 bois rouge, morceau de chevron 2/6 bois rouge 2,2 m.
- Le type de transport du modèle analysé, son itinéraire modèle (Danyi, Djodji, Badou, Atakpamé, Notsé, Kpélé, Tsévié, Davié, Lomé), sa liste de copie, son signataire et sa préfecture de suivi (à confirmer).

**Jeux de données issus des modèles 2 à 4**

- Produits : billes de teck de plus de 50 cm et de moins de 50 cm.
- Essences : Ceiba pentadra, Afzelia africana, Anogeissus leocarpus, Albizia ferruginea, Tectona grandis.
- Types d’autorisation : les quatre modèles analysés, avec leur série de numéro.
- Structures de suivi : celles citées dans les quatre modèles (directions régionales des Plateaux-Ouest, des Plateaux-Est et de la Maritime ; directions préfectorales de Wawa, Kpélé, Avé et Haho ; secteurs ODEF des Plateaux-Ouest et d’Asrama).
- Décret N°2021-083/PR du 11 août 2021 : texte fixe des modèles 3 et 4.

**B. Migration des données historiques (fichiers Word du Drive)**

| Étape | Action | Contrôle ou résultat |
| --- | --- | --- |
| 0. Préparation | Sauvegarde complète du Drive ; création de `_HISTORIQUE_ORIGINAUX` ; installation de LibreOffice ; configuration d’un lecteur par type de document | Sauvegarde confirmée par l’agent d’archives |
| 1. Inventaire | Parcours récursif du dossier source ; enregistrement du chemin, de l’extension, de la taille et de l’empreinte SHA-256 ; repérage des .doc, .docx et autres fichiers ; doublons exacts par empreinte | Lot créé avec ses compteurs |
| 2. Conversion | Conversion des .doc en .docx ; copie intacte des originaux | Fichiers convertis |
| 3. Lecture | Extraction du texte et de la mise en forme (zones colorées ou surlignées, si elles existent dans le Word) ; détection du type par le titre ; extraction des champs | `donnees_extraites` et `anomalies` renseignées |
| 4. Contrôles | Sommes par produit, cumuls, numéro unique, dates plausibles, importation retrouvée ; calcul d’un score de confiance | Statut : à vérifier, ou validé automatiquement selon le seuil |
| 5. Vérification | Écran à deux volets : correction, validation ou rejet | Enregistrement marqué vérifié |
| 6. Reprise et rangement | Création des enregistrements (source « importé ») ; copie vers `<Type>/<Année>/` ; écriture du JSON et de l’empreinte | Fichiers d’archive enregistrés |
| 7. Reconstitution | Traitement chronologique par importation : quotas, cumuls et compteurs positionnés sur le plus grand numéro trouvé | Rapport des écarts entre cumuls lus dans le document et cumuls recalculés |
| 8. Rapport et clôture | Rapport par année et par type ; trous de numérotation ; clôture du lot | Rapport exportable |

**Règles de la reprise**

- Opération non destructive : les originaux ne sont ni modifiés ni supprimés ; les fichiers sont copiés avant d’être rangés.
- Idempotence : un fichier déjà lu (même empreinte dans le même lot) n’est jamais importé deux fois.
- Pilote d’abord : une cinquantaine de documents par année pour mesurer le taux de lecture réussie (objectif proposé : 90 % sans correction, à valider), avant l’analyse complète.
- Traitement du plus ancien au plus récent.
- Un lot peut être annulé en bloc : seuls les enregistrements qu’il a créés sont supprimés.
- Les statistiques n’utilisent que les documents déclarés validés, un par un ou pour tout le lot.

**C. Passage d’un mode de déploiement à l’autre**

1. Le poste exporte ses PDF et JSON dans Drive (déjà fait à chaque établissement) et une sauvegarde MySQL.
2. L’instance centrale ou le serveur importe les JSON par la consolidation (idempotente par UUID) ou restaure la sauvegarde du poste.
3. L’unicité (type, année, numéro) empêch tout conflit, car un type n’est géré que par un poste.
4. Les compteurs sont repositionnés sur le plus grand numéro importé de chaque type et année.
5. La bascule se fait poste par poste ; le poste concerné passe ensuite en simple navigateur.

## Points ouverts et prochaines étapes

Dix-neuf points restent à confirmer ; les plus structurants sont le nombre de types de transport, le format du numéro et le format des fichiers Word historiques.

| N° | Question | Ce qu’elle décide |
| --- | --- | --- |
| 1 | Combien de types de transport, donc de postes ? | Volume du paramétrage et des modèles à produire |
| 2 | Que signifie « BN » dans le numéro, et la numérotation repart-elle à 1 chaque année ? | Règle RG01, colonnes du type de transport |
| 3 | Une autorisation d’importation concerne-t-elle toujours un seul type ? | Hypothèse H2 et contrôle de quota |
| 4 | Quels sont les autres modèles d’autorisation (textes fixes, parties variables) ? | Types, produits, modèles d’impression |
| 5 | Les fichiers historiques sont-ils en .doc ou .docx, avec ou sans zones colorées, et combien par année ? | Méthode et durée de la reprise |
| 6 | Le modèle d’impression est-il le Word (avec LibreOffice) ou un modèle Blade ? | Paramètre `DOCUMENT_ENGINE` |
| 7 | « Wawa » dépend-il du poste frontalier ? | Table `prefectures_suivi` et champ du transport |
| 8 | L’hébergement en ligne est-il autorisé pour ces données, et Internet est-il fiable dans les trois bâtiments ? | Choix entre les modes A, B et C |
| 9 | Le papier est-il pré-imprimé ou l’application imprime-t-elle tout ? | Mode d’impression |
| 10 | Une vérification publique par code QR est-elle souhaitée ? | Mode C et page publique |
| 11 | La validation se fait-elle en un ou deux niveaux ? | **Répondu** : aucun circuit ; l’agent établit puis indique si le dossier a été validé |
| 12 | Les smartphones déposent-ils des PDF et des photos, ou des Google Docs ? | Boîte de dépôt et accès à l’API Drive |

**Points ajoutés après réception des modèles 2 à 4**

| N° | Question | Ce qu’elle décide |
| --- | --- | --- |
| 13 | Que signifient « BN » (série des planches et chevrons) et « T » (série des billes de teck) ? Les mentions manuscrites « BN » et « Teck » en tête des modèles 3 et 4 relèvent-elles de la même classification ? | Séries de numérotation et classement dans Drive (RG01, RG26) |
| 14 | Les modèles 3 et 4 portent le numéro « /MERFPCCC/CAB/SG/DRF » : sont-ils numérotés par la direction ou par le Cabinet, et qui les signe ? | Profils, signataires, compteurs |
| 15 | Pouvez-vous envoyer les pages manquantes des modèles 3 et 4 (suite des articles, signature, validité, liste « Copie ») ? | Texte fixe et zones variables |
| 16 | Les autorisations de coupe et de dégagement suivent-elles un quota (pieds ou volume consommés par tranche) ? | Option `suivi_quota` de ces types |
| 17 | Le poste dédié à chaque type vaut-il aussi pour la coupe et le dégagement ? | Hypothèse H1 et numérotation par poste |
| 18 | Un renouvellement doit-il toujours se rattacher à une autorisation d’origine enregistrée dans l’application ? | RG23 et reprise de l’historique |
| 19 | Existe-t-il d’autres types d’autorisation (autres essences, autres produits, autres documents) ? | Types, champs et modèles à produire |

Le point 7 est tranché par le modèle 2 : la préfecture et le secteur de suivi sont des données, choisies parmi les structures de suivi.

**Prochaines étapes proposées**

1. Socle : migrations, référentiels, rôles, portée par type, journal d’audit.
2. Cœur métier : importations, quittances, transports, numérotation, contrôle des quotas.
3. Document : modèles, génération PDF et Word, impression, archivage Drive et JSON.
4. Statistiques : vues SQL, tableau de bord, rapports, exports.
5. Boîte de dépôt et rapprochement.
6. Reprise de l’historique : pilote, puis lots par année.
7. Consolidation multi-postes, recette, formation des agents et mise en service poste par poste.
