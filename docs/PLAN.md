# Plan de réalisation

Pile : Laravel 13, PHP 8.3, MySQL 8.4 (InnoDB, utf8mb4), Blade, jQuery, DomPDF, PhpWord, PhpSpreadsheet, spatie/laravel-permission.

## Phases (un commit chacune)

| Phase | Contenu |
| --- | --- |
| 0 | Lecture, plan, hypothèses, suivi, Git |
| 1 | Socle : assets, layout, composants, connexion, rôles et matrice, toutes les migrations, modèles, audit |
| 2 | Référentiels (menu 7) et seeders |
| 3 | Dossiers source, quittances, quotas (menu 3) |
| 4 | Autorisations de transport : numérotation, quota, circuit, impression (menu 2) |
| 5 | Coupe et dégagement (menu 9) |
| 6 | Archivage, boîte de dépôt, rapprochement (menu 4) |
| 7 | Tableau de bord et statistiques, consolidation (menus 1 et 6) |
| 8 | Reprise de l'historique (menu 5) |
| 9 | Administration (menu 8), vérification publique, démonstration, README |

## Ordre des migrations

postes → types_autorisation → users (actif, dernier_acces_le) → rôles → type_transport_user → parametres → signataires → structures_suivi → destinataires_copie → operateurs → produits → produit_type_transport → itineraires → etapes_itineraire → autorisations_source → lignes_source → quittances → transports → lignes_transport → compteurs_numero → structures_document → references_documentaires → essences → autorisations_coupe → lignes_essences → fichiers_archive → documents_entrants → lots_import → elements_import → executions_consolidation → anomalies_rapprochement → journal_audit → vues (`v_solde_importation`, `v_transports_mensuels`, `v_autorisations_mensuelles`).

## Modèles (`app/Models`)

Poste, TypeAutorisation, User, Parametre, Signataire, StructureSuivi, DestinataireCopie, Operateur, Produit, Itineraire, EtapeItineraire, AutorisationSource, LigneSource, Quittance, Transport, LigneTransport, CompteurNumero, StructureDocument, ReferenceDocumentaire, Essence, AutorisationCoupe, LigneEssence, FichierArchive, DocumentEntrant, LotImport, ElementImport, ExecutionConsolidation, AnomalieRapprochement, JournalAudit.
Traits : `AUuidEtPoste`, `CycleDeVie` (transports et coupe), `Auditable`.

## Services (`app/Services`)

NumerotationService, QuotaService, DossierService (circuit commun), TransportService, CoupeService, SourceService, QuittanceService, ReferentielService, Document\{BalisesService, MoteurDocument, MoteurBlade, MoteurWord}, ArchiveService, DepotService, RapprochementService, ConsolidationService, RepriseService, LecteurWord, StatistiqueService, ExportService, AuditService, SauvegardeService, ModeleDocumentService. Support : NombreEnLettres, Format.

## Routes (préfixes)

`/connexion`, `/mon-compte`, `/` (tableau de bord), `/transports`, `/dossiers-source`, `/quotas`, `/quittances`, `/depot`, `/archives`, `/rapprochement`, `/reprise`, `/statistiques`, `/referentiels/{ressource}`, `/administration/*`, `/coupes`, `/verification/{uuid}` (publique, optionnelle).

Toutes sous middleware `auth` (sauf connexion et vérification), chaque action contrôlée par une Policy ou une capacité (`config/droits.php`).
