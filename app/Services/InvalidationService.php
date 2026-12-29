<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, Invalidation, Transport, TransportHistorique, User};
use Illuminate\Support\Facades\DB;

/**
 * Statut administratif d'un document : VALIDE ou INVALIDÉ (second cahier, §5). Un document invalidé n'est jamais
 * supprimé : il sort des statistiques, garde son original, et l'opération est gardée avec son motif, sa date et son
 * auteur. Le rétablissement est tracé de la même façon. Pour une autorisation, le statut est « dossier_valide »
 * (un transport rétabli reprend du quota : on vérifie qu'il en reste).
 */
class InvalidationService
{
    public function __construct(private DossierService $dossiers) {}

    public function invalider(Transport|AutorisationCoupe|TransportHistorique $doc, string $motif, User $user): void
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetier('Indiquez le motif de l’invalidation.');
        }
        if ($this->estInvalide($doc)) {
            throw new RegleMetier('Ce document est déjà invalidé.');
        }
        $this->changer($doc, false, 'invalidation', $motif, $user);
    }

    public function retablir(Transport|AutorisationCoupe|TransportHistorique $doc, ?string $motif, User $user): void
    {
        if (! $this->estInvalide($doc)) {
            throw new RegleMetier('Ce document n’est pas invalidé.');
        }
        $this->changer($doc, true, 'retablissement', trim((string) $motif) ?: null, $user);
    }

    public function estInvalide(Transport|AutorisationCoupe|TransportHistorique $doc): bool
    {
        return $doc instanceof TransportHistorique ? ! $doc->valide : $doc->dossier_valide === false;
    }

    private function changer(Transport|AutorisationCoupe|TransportHistorique $doc, bool $valide, string $action, ?string $motif, User $user): void
    {
        DB::transaction(function () use ($doc, $valide, $action, $motif, $user) {
            if ($doc instanceof TransportHistorique) {
                $doc->newQuery()->whereKey($doc->getKey())->lockForUpdate()->first();
                $doc->update(['valide' => $valide]);
                \Illuminate\Support\Facades\Cache::forget('menu.types_avec_documents');
                \App\Support\CacheDrive::oublier(); // l'acte n'est plus (ou de nouveau) compté
                // Quota des autorisations de coupe ou d'importation qu'il cite
                $citees = app(\App\Services\TransportsHistoriques\AutorisationsCiteesService::class);
                $citees->recalculer($citees->idsPour($doc));
            } else {
                // Verrou, règles de la famille, quota, JSON archivé et journal : comme la décision après impression
                $this->dossiers->decider($doc, $valide);
            }
            Invalidation::create(['objet_type' => $doc->getMorphClass(), 'objet_id' => $doc->getKey(), 'action' => $action, 'motif' => $motif, 'user_id' => $user->id]);
            AuditService::noter($action, $doc, ['valide' => ! $valide], ['valide' => $valide, 'motif' => $motif]);
        }, 5);
    }
}
