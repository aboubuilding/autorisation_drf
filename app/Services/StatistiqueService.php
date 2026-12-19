<?php

namespace App\Services;

use App\Models\{AnomalieRapprochement, AutorisationCoupe, AutorisationSource, DocumentEntrant, FichierArchive, Transport, TypeAutorisation, User};
use App\Repositories\StatistiqueRepository;
use App\Support\Format;
use Illuminate\Support\Facades\DB;

class StatistiqueService
{
    public const RAPPORTS = [
        'volumes_produit' => 'Volumes par produit', 'activite_operateur' => 'Activité par opérateur', 'itineraires' => 'Itinéraires',
        'transports_mois' => 'Transports par mois', 'annulees' => 'Autorisations annulées', 'expires' => 'Documents expirés', 'delais' => 'Délais d’émission',
    ];

    public function __construct(private StatistiqueRepository $repo, private QuotaService $quota) {}

    /** Compteurs du périmètre de l'utilisateur (menu 1). */
    public function accueil(User $user, array $f): array
    {
        $type = $f['type'] ?? null;
        $periode = $f['periode'] ?? 'mois';
        $debut = match ($periode) {
            'jour' => today(), 'annee' => today()->startOfYear(), default => today()->startOfMonth(),
        };
        $requetes = [Transport::class => Transport::dansPortee($user)->when($type, fn ($q) => $q->where('type_transport_id', $type)),
            AutorisationCoupe::class => AutorisationCoupe::dansPortee($user)->when($type, fn ($q) => $q->where('type_autorisation_id', $type))];
        $compter = fn (callable $filtre) => collect($requetes)->sum(fn ($q) => $filtre(clone $q)->count());

        $recentes = collect($requetes)->flatMap(fn ($q, $classe) => (clone $q)->emis()->with('type')->orderByDesc('valide_le')->limit(8)->get())
            ->sortByDesc('valide_le')->take(8);
        $expirent = collect($requetes)->flatMap(fn ($q) => (clone $q)->emis()->with('type')
            ->whereBetween('date_expiration', [today()->toDateString(), today()->addDays(2)->toDateString()])->orderBy('date_expiration')->limit(20)->get());
        $types = $user->idsTypesAutorises();

        return [
            'compteurs' => [
                'brouillon' => $compter(fn ($q) => $q->where('statut', 'brouillon')),
                'a_verifier' => $compter(fn ($q) => $q->where('statut', 'a_verifier')),
                'validees_jour' => $compter(fn ($q) => $q->emis()->whereDate('valide_le', today())),
                'validees' => $compter(fn ($q) => $q->emis()->whereDate('valide_le', '>=', $debut)),
                'annulees_jour' => $compter(fn ($q) => $q->where('statut', 'annule')->whereDate('annule_le', today())),
                'annulees' => $compter(fn ($q) => $q->where('statut', 'annule')->whereDate('annule_le', '>=', $debut)),
            ],
            'depot' => DocumentEntrant::whereIn('statut', ['nouveau', 'en_traitement'])->count(),
            'alertes' => $this->quota->alertes($types)->groupBy('autorisation_importation_id')->take(8),
            'recentes' => $recentes, 'expirent' => $expirent,
            'dernier_depot' => FichierArchive::where('nature', 'pdf')->max('updated_at'),
            'file_archivage' => $compter(fn ($q) => $q->emis()->whereNull('chemin_archive')->where('source', 'application')),
            'anomalies' => AnomalieRapprochement::whereNull('resolue_le')->count(),
        ];
    }

    public function tableau(User $user, array $f): array
    {
        $donnees = [
            'total' => $this->repo->base($user, $f)->count(),
            'produits' => $this->repo->parProduit($user, $f), 'mois' => $this->repo->parMois($user, $f),
            'operateurs' => $this->repo->operateurs($user, $f), 'itineraires' => $this->repo->itineraires($user, $f),
            'sources' => $this->repo->parSource($user, $f),
        ];
        // Comparaison de deux périodes
        if (! empty($f['du2']) || ! empty($f['au2'])) {
            $g = array_merge($f, ['du' => $f['du2'] ?? null, 'au' => $f['au2'] ?? null]);
            $donnees['comparaison'] = ['total' => $this->repo->base($user, $g)->count(), 'produits' => $this->repo->parProduit($user, $g)->keyBy('id')];
        }

        return $donnees;
    }

    /** @return array{0: array, 1: \Illuminate\Support\Collection} entêtes et lignes */
    public function rapport(string $code, User $user, array $f): array
    {
        $ids = $user->idsTypesAutorises();

        return match ($code) {
            'volumes_produit' => [['Produit', 'Autorisations', 'Quantité'],
                $this->repo->parProduit($user, $f)->map(fn ($l) => [$l->libelle, (int) $l->nombre, (int) $l->quantite])],
            'activite_operateur' => [['Opérateur', 'Autorisations', 'Quantité'],
                $this->repo->operateurs($user, $f, 500)->map(fn ($l) => [$l->libelle, (int) $l->nombre, (int) $l->quantite])],
            'itineraires' => [['Itinéraire', 'Autorisations'], $this->repo->itineraires($user, $f, 200)->map(fn ($l) => [$l->libelle, (int) $l->nombre])],
            'transports_mois' => [['Année', 'Mois', 'Produit', 'Autorisations', 'Quantité'],
                $this->repo->transportsMensuels($user, $f)->map(fn ($l) => [(int) $l->annee, Format::mois((int) $l->mois), $l->libelle_court, (int) $l->nombre, (int) $l->quantite])],
            'annulees' => [['Numéro', 'Type', 'Motif', 'Annulée le'], $this->periode(Transport::dansPortee($user)->where('statut', 'annule'), 'annule_le', $f)
                ->with('type')->orderByDesc('annule_le')->limit(5000)->get()->map(fn ($t) => [$t->numero_complet, $t->type->libelle, $t->motif_annulation, Format::date($t->annule_le)])],
            'expires' => [['Numéro', 'Type', 'Signature', 'Expiration'], $this->periode(Transport::dansPortee($user)->emis(), 'date_expiration', $f)
                ->whereDate('date_expiration', '<', today())->with('type')->orderByDesc('date_expiration')->limit(5000)->get()
                ->map(fn ($t) => [$t->numero_complet, $t->type->libelle, Format::date($t->date_signature), Format::date($t->date_expiration)])],
            'delais' => [['Type', 'Autorisations', 'Délai moyen (minutes)', 'Délai maximal (minutes)'],
                DB::table('transports as t')->join('types_autorisation as y', 'y.id', '=', 't.type_transport_id')
                    ->whereNull('t.deleted_at')->whereIn('t.statut', ['valide', 'imprime'])->where('t.source', 'application')
                    ->when($ids !== null, fn ($q) => $q->whereIn('t.type_transport_id', $ids))
                    ->when(! empty($f['du']), fn ($q) => $q->whereDate('t.date_signature', '>=', $f['du']))
                    ->when(! empty($f['au']), fn ($q) => $q->whereDate('t.date_signature', '<=', $f['au']))
                    ->groupBy('y.libelle')->selectRaw('y.libelle, COUNT(*) n, AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.valide_le)) moyen, MAX(TIMESTAMPDIFF(MINUTE, t.created_at, t.valide_le)) maxi')
                    ->get()->map(fn ($l) => [$l->libelle, (int) $l->n, (int) round($l->moyen), (int) $l->maxi])],
            default => abort(404),
        };
    }

    private function periode($q, string $colonne, array $f)
    {
        return $q->when(! empty($f['du']), fn ($w) => $w->whereDate($colonne, '>=', $f['du']))
            ->when(! empty($f['au']), fn ($w) => $w->whereDate($colonne, '<=', $f['au']))
            ->when(! empty($f['type']), fn ($w) => $w->where('type_transport_id', $f['type']));
    }

    /** Alertes : sous le seuil, ou soldées depuis moins de 30 jours. */
    public function alertes(?array $types)
    {
        $soldees = DB::table('v_solde_importation as v')->join('autorisations_source as a', 'a.id', '=', 'v.autorisation_importation_id')
            ->join('produits as p', 'p.id', '=', 'v.produit_id')->join('operateurs as o', 'o.id', '=', 'v.operateur_id')
            ->where('v.statut', 'soldee')->where('a.updated_at', '>=', now()->subDays(30))
            ->when($types !== null, fn ($q) => $q->whereIn('v.type_transport_id', $types))
            ->select('v.*', 'a.reference', 'o.raison_sociale', 'p.libelle_court')->get();

        return $this->quota->alertes($types)->concat($soldees);
    }

    /** Registre par type et par année, les deux familles. */
    public function registre(TypeAutorisation $type, int $annee)
    {
        if ($type->famille->value === 'transport') {
            return Transport::where('type_transport_id', $type->id)->where('annee', $annee)->whereNotNull('numero_seq')
                ->with('operateur', 'lignes.produit')->orderBy('numero_seq')->get()->map(fn ($t) => [$t->numero_complet, Format::date($t->date_signature),
                    $t->operateur?->raison_sociale, $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', '), $t->statut->libelle()]);
        }

        return AutorisationCoupe::where('type_autorisation_id', $type->id)->where('annee', $annee)->whereNotNull('numero_seq')
            ->with('beneficiaire', 'essences.essence')->orderBy('numero_seq')->get()->map(fn ($a) => [$a->numero_complet, Format::date($a->date_signature),
                $a->beneficiaire?->raison_sociale, $a->nb_pieds.' pieds : '.$a->essences->pluck('essence.nom_commun')->implode(', '), $a->statut->libelle()]);
    }

    public function sourcesOuvertes(): int
    {
        return AutorisationSource::where('statut', 'ouverte')->count();
    }
}
