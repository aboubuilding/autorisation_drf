<?php

namespace App\Repositories;

use App\Enums\StatutDossier;
use App\Models\{Transport, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Requêtes statistiques (RG17 : validés et importés vérifiés ; ni brouillons ni annulés). */
class StatistiqueRepository
{
    /** Transports comptés, dans la portée de l'utilisateur et selon les filtres. */
    public function base(User $user, array $f): Builder
    {
        $q = Transport::query()->dansPortee($user)->emis()
            ->where(fn ($w) => $w->where('transports.source', 'application')->orWhere('transports.verifie', true));
        foreach (['type' => 'type_transport_id', 'operateur' => 'operateur_id', 'source' => 'source'] as $cle => $colonne) {
            if (! empty($f[$cle])) {
                $q->where("transports.$colonne", $f[$cle]);
            }
        }
        if (! empty($f['du'])) {
            $q->whereDate('date_signature', '>=', $f['du']);
        }
        if (! empty($f['au'])) {
            $q->whereDate('date_signature', '<=', $f['au']);
        }
        if (! empty($f['produit'])) {
            $q->whereHas('lignes', fn ($l) => $l->where('produit_id', $f['produit'])->where('quantite', '>', 0));
        }

        return $q;
    }

    private function lignes(User $user, array $f)
    {
        return DB::table('lignes_transport as lt')->join('produits as p', 'p.id', '=', 'lt.produit_id')
            ->joinSub($this->base($user, $f)->select('transports.id', 'transports.date_signature', 'transports.operateur_id'), 't', 't.id', '=', 'lt.transport_id')
            ->where('lt.quantite', '>', 0)->when(! empty($f['produit']), fn ($q) => $q->where('p.id', $f['produit']));
    }

    public function parProduit(User $user, array $f)
    {
        return $this->lignes($user, $f)->groupBy('p.id', 'p.libelle_court', 'p.ordre_detail')->orderBy('p.ordre_detail')
            ->selectRaw('p.id, p.libelle_court as libelle, SUM(lt.quantite) as quantite, COUNT(DISTINCT t.id) as nombre')->get();
    }

    public function parMois(User $user, array $f)
    {
        return $this->base($user, $f)->selectRaw("DATE_FORMAT(date_signature, '%Y-%m') as mois, COUNT(*) as nombre")
            ->groupBy('mois')->orderBy('mois')->get();
    }

    public function operateurs(User $user, array $f, int $limite = 10)
    {
        return DB::table('operateurs as o')->joinSub($this->base($user, $f)->select('transports.id', 'transports.operateur_id'), 't', 't.operateur_id', '=', 'o.id')
            ->leftJoin('lignes_transport as lt', 'lt.transport_id', '=', 't.id')
            ->groupBy('o.id', 'o.raison_sociale')->selectRaw('o.id, o.raison_sociale as libelle, COUNT(DISTINCT t.id) as nombre, SUM(lt.quantite) as quantite')
            ->orderByDesc('nombre')->limit($limite)->get();
    }

    public function itineraires(User $user, array $f, int $limite = 10)
    {
        return $this->base($user, $f)->whereNotNull('itineraire_texte')->selectRaw('itineraire_texte as libelle, COUNT(*) as nombre')
            ->groupBy('itineraire_texte')->orderByDesc('nombre')->limit($limite)->get();
    }

    public function parSource(User $user, array $f)
    {
        return $this->base($user, $f)->selectRaw('source, COUNT(*) as nombre')->groupBy('source')->toBase()->get()
            ->mapWithKeys(fn ($l) => [$l->source => (int) $l->nombre]);
    }

    /** Évolution mensuelle des deux familles, depuis la vue. */
    public function autorisationsMensuelles(User $user, int $annee)
    {
        $ids = $user->idsTypesAutorises();

        return DB::table('v_autorisations_mensuelles')->where('annee', $annee)->when($ids !== null, fn ($q) => $q->whereIn('type_autorisation_id', $ids))
            ->groupBy('famille', 'mois')->selectRaw('famille, mois, SUM(nb_autorisations) as nombre')->get();
    }

    public function transportsMensuels(User $user, array $f)
    {
        $ids = $user->idsTypesAutorises();

        return DB::table('v_transports_mensuels as v')->join('produits as p', 'p.id', '=', 'v.produit_id')
            ->when($ids !== null, fn ($q) => $q->whereIn('v.type_transport_id', $ids))
            ->when(! empty($f['type']), fn ($q) => $q->where('v.type_transport_id', $f['type']))
            ->when(! empty($f['operateur']), fn ($q) => $q->where('v.operateur_id', $f['operateur']))
            ->when(! empty($f['du']), fn ($q) => $q->whereRaw('v.annee * 100 + v.mois >= ?', [(int) date('Ym', strtotime($f['du']))]))
            ->when(! empty($f['au']), fn ($q) => $q->whereRaw('v.annee * 100 + v.mois <= ?', [(int) date('Ym', strtotime($f['au']))]))
            ->groupBy('v.annee', 'v.mois', 'p.libelle_court')->selectRaw('v.annee, v.mois, p.libelle_court, SUM(v.nb_autorisations) as nombre, SUM(v.quantite) as quantite')
            ->orderBy('v.annee')->orderBy('v.mois')->get();
    }

    public function statutsAnnules(): string
    {
        return StatutDossier::Annule->value;
    }
}
