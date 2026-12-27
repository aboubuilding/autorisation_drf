<?php

namespace App\Services;

use App\Enums\{SourceDonnee, StatutDossier};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, JournalAudit, Signataire, Transport, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Commun aux deux familles : brouillon → établie → imprimée (ou annulée), puis décision « validé / non validé ». */
class DossierService
{
    public function __construct(private NumerotationService $numerotation, private ArchiveService $archive) {}

    /** @return TransportService|CoupeService */
    public function regles(Model $dossier)
    {
        return app($dossier instanceof Transport ? TransportService::class : CoupeService::class);
    }

    /** Établissement : contrôles, instantané du quota, numéro, signataire, puis PDF et archivage. */
    public function etablir(Transport|AutorisationCoupe $d, User $user, ?string $dateSignature = null): void
    {
        DB::transaction(function () use ($d, $user, $dateSignature) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh();
            $this->exiger($d, [StatutDossier::Brouillon], 'Seul un brouillon peut être établi.');
            $regles = $this->regles($d);
            $regles->verrouiller($d);
            $this->controler($d);

            $date = $dateSignature ? \Illuminate\Support\Carbon::parse($dateSignature) : today();
            $signataire = Signataire::enVigueur($date) ?? throw new RegleMetier('Aucun signataire en vigueur à la date de signature.');
            $regles->figer($d);
            $this->numerotation->attribuer($d, $date);
            $d->fill([
                'statut' => StatutDossier::Valide, 'source' => SourceDonnee::Application, 'verifie' => true,
                'date_signature' => $date,
                'date_expiration' => $d->type->validite_jours ? $date->copy()->addDays($d->type->validite_jours) : null,
                'signataire_id' => $signataire->id, 'valide_par' => $user->id, 'valide_le' => now(),
            ])->save();
            $regles->apresChangement($d);
            AuditService::noter('etablissement', $d, null, ['numero' => $d->numero_complet]);
        }, 5);

        // Hors transaction : un échec du Drive n'annule pas l'établissement (RG13)
        $this->archive->archiverSansEchec($d->refresh());
    }

    /** Après impression : le dossier a-t-il été validé ? Seuls les validés sont comptés ; modifiable en cas d’erreur. */
    public function decider(Transport|AutorisationCoupe $d, bool $valide): void
    {
        DB::transaction(function () use ($d, $valide) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh();
            $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'La décision se prend sur une autorisation établie.');
            $regles = $this->regles($d);
            $regles->verrouiller($d);
            // Repasser de « non validé » à « validé » reprend du quota : on vérifie qu'il en reste
            if ($valide && $d->dossier_valide === false && $d instanceof Transport && $d->type->suivi_quota && $d->dossierSource) {
                $erreurs = app(QuotaService::class)->depassements($d->dossierSource, $d->lignes()->pluck('quantite', 'produit_id')->all(), $d->id);
                if ($erreurs) {
                    throw RegleMetier::liste($erreurs);
                }
            }
            $avant = $d->dossier_valide;
            $d->update(['dossier_valide' => $valide]);
            $regles->apresChangement($d);
            AuditService::noter('decision', $d, ['dossier_valide' => $avant], ['dossier_valide' => $valide]);
        }, 5);
        $this->archive->archiverSansEchec($d->refresh());
    }

    /**
     * Numéro d'un ancien document repris, renseigné (ou corrigé) après coup par un utilisateur autorisé. Le numéro
     * doit être libre pour l'année ; le compteur est avancé s'il le faut ; les fichiers archivés sont renommés.
     */
    public function renseignerNumero(Transport|AutorisationCoupe $d, int $numero): void
    {
        DB::transaction(function () use ($d, $numero) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh()->loadMissing('type');
            $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'Le numéro se renseigne sur une autorisation enregistrée.');
            if ($d->source !== SourceDonnee::Importe) {
                throw new RegleMetier('Le numéro d’une autorisation établie par l’application ne se modifie pas.');
            }
            $complet = $this->numerotation->formater($d->type, $numero);
            if ($d->newQuery()->withTrashed()->where('annee', $d->annee)->where('numero_complet', $complet)->whereKeyNot($d->getKey())->exists()) {
                throw new RegleMetier("Le numéro $complet est déjà attribué pour {$d->annee}.");
            }
            $ancienneBase = $this->archive->cheminBase($d);
            $avant = $d->numero_complet;
            $d->update(['numero_seq' => $numero, 'numero_complet' => $complet]);
            $this->numerotation->positionner($d->type, $d->annee, $numero);
            $this->archive->renommer($d, $ancienneBase);
            AuditService::noter('numero', $d, ['numero' => $avant], ['numero' => $complet]);
        }, 5);
    }

    /** Annulation motivée : quota libéré, numéro conservé, JSON archivé mis à jour (RG09). */
    public function annuler(Transport|AutorisationCoupe $d, User $user, string $motif): void
    {
        if (trim($motif) === '') {
            throw new RegleMetier('Le motif d’annulation est obligatoire.');
        }
        DB::transaction(function () use ($d, $user, $motif) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh();
            $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'Seule une autorisation établie peut être annulée.');
            $this->regles($d)->verrouiller($d);
            $d->update(['statut' => StatutDossier::Annule, 'motif_annulation' => $motif, 'annule_par' => $user->id, 'annule_le' => now()]);
            $this->regles($d)->apresChangement($d);
            AuditService::noter('annulation', $d, null, ['motif' => $motif]);
        }, 5);
        $this->archive->archiverSansEchec($d->refresh());
    }

    /** Chaque impression et réimpression est comptée et tracée (RG11). */
    public function imprimer(Transport|AutorisationCoupe $d, string $mode = 'complet'): void
    {
        $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'Seule une autorisation établie peut être imprimée.');
        $d->update(['statut' => StatutDossier::Imprime, 'nb_impressions' => $d->nb_impressions + 1, 'derniere_impression_le' => now()]);
        AuditService::noter('impression', $d, null, ['mode' => $mode, 'numero_impression' => $d->nb_impressions]);
    }

    /**
     * Suppression. Un dossier établi est retiré des listes, des statistiques et du quota ; son numéro n'est pas
     * réattribué et le JSON archivé le signale comme supprimé (la consolidation ne le recrée pas).
     */
    public function supprimer(Transport|AutorisationCoupe $d, ?string $motif = null): void
    {
        if ($d->statut === StatutDossier::Brouillon) {
            $d->delete();

            return;
        }
        if (trim((string) $motif) === '') {
            throw new RegleMetier('Le motif de la suppression est obligatoire.');
        }
        DB::transaction(function () use ($d, $motif) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh();
            $regles = $this->regles($d);
            $regles->verrouiller($d);
            $d->delete();
            $regles->apresChangement($d);
            AuditService::noter('suppression_dossier', $d, null, ['numero' => $d->numero_complet, 'motif' => $motif]);
        }, 5);
        try {
            $this->archive->ecrireJson($d->loadMissing('type'));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Historique des commentaires et des actions du dossier. */
    public function historique(Model $d)
    {
        return JournalAudit::with('user')->where('objet_type', $d->getMorphClass())->where('objet_id', $d->getKey())
            ->whereNotIn('action', ['modification'])->orderByDesc('id')->get();
    }

    private function controler(Model $d): void
    {
        $erreurs = $this->regles($d)->erreurs($d->refresh());
        if ($erreurs) {
            throw RegleMetier::liste($erreurs);
        }
    }

    private function exiger(Model $d, array $statuts, string $message): void
    {
        if (! in_array($d->statut, $statuts, true)) {
            throw new RegleMetier($message);
        }
    }
}
