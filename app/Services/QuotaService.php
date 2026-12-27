<?php

namespace App\Services;

use App\Enums\{StatutDossier, StatutSource};
use App\Models\{AutorisationSource, Parametre, Transport};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Suivi des quotas par produit (RG04 à RG06, RG18). */
class QuotaService
{
    /**
     * Situation par produit : [produit_id => [produit, total, deja, restant]].
     *  - deja : déjà transporté avant l'application (quantité antérieure) + autorisations établies et non invalidées ;
     *  - restant : disponible pour de nouvelles autorisations (quota − déjà).
     * Une autorisation annulée ou invalidée rend ses quantités au quota. $avant limite aux établissements antérieurs (RG06).
     */
    public function situation(AutorisationSource $source, ?int $excluTransport = null, $avant = null): Collection
    {
        $deja = DB::table('lignes_transport as lt')
            ->join('transports as t', 't.id', '=', 'lt.transport_id')
            ->where('t.autorisation_importation_id', $source->id)
            ->whereIn('t.statut', StatutDossier::emis())->whereNull('t.deleted_at')
            ->where(fn ($q) => $q->whereNull('t.dossier_valide')->orWhere('t.dossier_valide', true))
            ->when($excluTransport, fn ($q) => $q->where('t.id', '!=', $excluTransport))
            ->when($avant, fn ($q) => $q->where('t.valide_le', '<', $avant))
            ->groupBy('lt.produit_id')->selectRaw('lt.produit_id, SUM(lt.quantite) as q')->pluck('q', 'produit_id');

        return $source->lignes()->with('produit')->get()->sortBy('produit.ordre_detail')->mapWithKeys(function ($l) use ($deja) {
            $d = (int) $l->quantite_anterieure + (int) ($deja[$l->produit_id] ?? 0);

            return [$l->produit_id => ['produit' => $l->produit, 'total' => (int) $l->quantite_autorisee,
                'deja' => $d, 'restant' => (int) $l->quantite_autorisee - $d]];
        });
    }

    /** Cumuls d'un transport : instantané figé s'il existe, calcul sinon (RG05). */
    public function cumuls(Transport $t): Collection
    {
        $t->loadMissing('lignes.produit');
        if ($t->lignes->whereNotNull('total_autorise')->isNotEmpty()) {
            return $t->lignes->sortBy('produit.ordre_detail')->map(fn ($l) => [
                'produit' => $l->produit, 'total' => (int) $l->total_autorise, 'deja' => (int) $l->deja_transporte,
                'quantite' => (int) $l->quantite, 'restant' => (int) $l->restant,
            ])->values();
        }
        $quantites = $t->lignes->pluck('quantite', 'produit_id');

        return $t->dossierSource ? $this->situation($t->dossierSource, $t->id)->map(function ($s, $pid) use ($quantites) {
            $q = (int) ($quantites[$pid] ?? 0);

            return ['produit' => $s['produit'], 'total' => $s['total'], 'deja' => $s['deja'], 'quantite' => $q, 'restant' => $s['restant'] - $q];
        })->values() : collect();
    }

    /** Messages de dépassement ; vide si le quota est respecté. */
    public function depassements(AutorisationSource $source, array $quantites, ?int $excluTransport = null): array
    {
        $situation = $this->situation($source, $excluTransport);
        $erreurs = [];
        foreach ($quantites as $produitId => $q) {
            if ((int) $q <= 0) {
                continue;
            }
            $s = $situation[$produitId] ?? null;
            if (! $s) {
                $erreurs[] = 'Un produit saisi ne figure pas sur le dossier source.';
            } elseif ((int) $q > $s['restant']) {
                $erreurs[] = "Dépassement pour « {$s['produit']->libelle_court} » : {$q} demandés, {$s['restant']} restants.";
            }
        }

        return $erreurs;
    }

    /** Une autorisation est soldée quand le restant est nul pour tous les produits (RG18). */
    public function majStatut(AutorisationSource $source): void
    {
        if ($source->statut === StatutSource::Annulee) {
            return;
        }
        $situation = $this->situation($source);
        $soldee = $situation->isNotEmpty() && $situation->every(fn ($s) => $s['restant'] <= 0);
        $source->update(['statut' => $soldee ? StatutSource::Soldee : StatutSource::Ouverte]);
    }

    /** Condition SQL « restant sous le seuil » sur une ligne de v_solde_importation. */
    public function conditionAlerte(): array
    {
        $seuil = (float) Parametre::valeur('seuil_alerte_quota', 10);

        return Parametre::valeur('seuil_alerte_mode', 'pourcentage') === 'quantite'
            ? ['restant <= ?', [$seuil]]
            : ['restant <= quantite_autorisee * ? / 100', [$seuil]];
    }

    /** Lignes en alerte (importations ouvertes), pour les types visibles. */
    public function alertes(?array $typeIds = null): Collection
    {
        [$sql, $liaisons] = $this->conditionAlerte();

        return DB::table('v_solde_importation as v')
            ->join('autorisations_source as a', 'a.id', '=', 'v.autorisation_importation_id')
            ->join('produits as p', 'p.id', '=', 'v.produit_id')
            ->join('operateurs as o', 'o.id', '=', 'v.operateur_id')
            ->where('v.statut', 'ouverte')->whereRaw($sql, $liaisons)
            ->when($typeIds !== null, fn ($q) => $q->whereIn('v.type_transport_id', $typeIds))
            ->select('v.*', 'a.reference', 'o.raison_sociale', 'p.libelle_court')
            ->orderBy('v.restant')->get();
    }
}
