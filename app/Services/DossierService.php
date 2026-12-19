<?php

namespace App\Services;

use App\Enums\{SourceDonnee, StatutDossier};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, JournalAudit, Signataire, Transport, User};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Circuit commun aux deux familles : brouillon → à vérifier → validé → imprimé, ou annulé (RG07). */
class DossierService
{
    public function __construct(private NumerotationService $numerotation, private ArchiveService $archive) {}

    /** @return TransportService|CoupeService */
    public function regles(Model $dossier)
    {
        return app($dossier instanceof Transport ? TransportService::class : CoupeService::class);
    }

    public function soumettre(Transport|AutorisationCoupe $d): void
    {
        $this->exiger($d, [StatutDossier::Brouillon], 'Seul un brouillon peut être soumis à vérification.');
        $this->controler($d);
        $d->update(['statut' => StatutDossier::AVerifier, 'verifie' => false]);
        AuditService::noter('soumission', $d);
    }

    public function verifier(Transport|AutorisationCoupe $d, ?string $commentaire = null): void
    {
        $this->exiger($d, [StatutDossier::AVerifier], 'Le dossier n’est pas à vérifier.');
        $this->controler($d);
        $d->update(['verifie' => true]);
        AuditService::noter('verification', $d, null, ['commentaire' => $commentaire]);
    }

    public function renvoyer(Transport|AutorisationCoupe $d, string $motif): void
    {
        $this->exiger($d, [StatutDossier::AVerifier], 'Seul un dossier à vérifier peut être renvoyé en brouillon.');
        $d->update(['statut' => StatutDossier::Brouillon, 'verifie' => false]);
        AuditService::noter('renvoi', $d, null, ['commentaire' => $motif]);
    }

    /** Validation : contrôles, instantané du quota, numéro, signature, puis PDF et archivage. */
    public function valider(Transport|AutorisationCoupe $d, User $user, ?string $dateSignature = null): void
    {
        DB::transaction(function () use ($d, $user, $dateSignature) {
            $d->newQuery()->whereKey($d->getKey())->lockForUpdate()->first();
            $d->refresh();
            $deux = $d->type->niveaux_validation === 2;
            $this->exiger($d, $deux ? [StatutDossier::AVerifier] : [StatutDossier::Brouillon, StatutDossier::AVerifier],
                $deux ? 'Ce type exige une vérification avant validation.' : 'Ce dossier ne peut plus être validé.');
            if ($deux && ! $d->verifie) {
                throw new RegleMetier('Le dossier doit d’abord être marqué vérifié.');
            }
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
            AuditService::noter('validation', $d, null, ['numero' => $d->numero_complet]);
        }, 5);

        // Hors transaction : un échec du Drive n'annule pas la validation (RG13)
        $this->archive->archiverSansEchec($d->refresh());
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
            $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'Seule une autorisation validée peut être annulée.');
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
        $this->exiger($d, [StatutDossier::Valide, StatutDossier::Imprime], 'Seule une autorisation validée peut être imprimée.');
        $d->update(['statut' => StatutDossier::Imprime, 'nb_impressions' => $d->nb_impressions + 1, 'derniere_impression_le' => now()]);
        AuditService::noter('impression', $d, null, ['mode' => $mode, 'numero_impression' => $d->nb_impressions]);
    }

    public function supprimerBrouillon(Transport|AutorisationCoupe $d): void
    {
        $this->exiger($d, [StatutDossier::Brouillon], 'Seul un brouillon peut être abandonné.');
        $d->delete();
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
