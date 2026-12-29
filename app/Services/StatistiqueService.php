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
        'par_prefecture' => 'Par préfecture', 'transports_mois' => 'Transports par mois', 'annulees' => 'Autorisations annulées', 'expires' => 'Documents expirés', 'delais' => 'Délais d’émission',
    ];

    public function __construct(private StatistiqueRepository $repo, private QuotaService $quota) {}

    /** Tableau de bord : chiffres clés de chaque type d'autorisation sur la période, et points à surveiller. */
    public function accueil(User $user, array $f): array
    {
        $type = $f['type'] ?? null;
        $types = $user->idsTypesAutorises();
        $requetes = [Transport::class => Transport::dansPortee($user)->when($type, fn ($q) => $q->where('type_transport_id', $type)),
            AutorisationCoupe::class => AutorisationCoupe::dansPortee($user)->when($type, fn ($q) => $q->where('type_autorisation_id', $type))];
        $compter = fn (callable $filtre) => collect($requetes)->sum(fn ($q) => $filtre(clone $q)->count());

        // Par famille (coupe, transport) : derniers actes émis et actes qui expirent sous deux jours
        $famille = fn (string $classe) => $classe === Transport::class ? 'transport' : 'coupe';
        // Relations affichées chargées d'avance (type, bénéficiaire) : pas de requête par ligne
        $avec = fn (string $classe) => ['type:id,libelle,code,famille', $classe === Transport::class ? 'operateur:id,raison_sociale' : 'beneficiaire:id,raison_sociale'];
        $recentes = collect($requetes)->mapWithKeys(fn ($q, $classe) => [$famille($classe) => (clone $q)->with($avec($classe))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get()]);
        // Transports : les derniers ajoutés, qu'ils soient saisis ou lus dans le Drive
        $recentes['transport'] = $recentes['transport']->concat($this->drive($user, ['type' => $type])->with('type')
            ->orderByDesc('transports_historiques.created_at')->orderByDesc('transports_historiques.id')->limit(6)->get())
            ->sortByDesc(fn ($d) => $d->created_at)->take(6)->values();
        $expirent = collect($requetes)->mapWithKeys(fn ($q, $classe) => [$famille($classe) => (clone $q)->emis()->with($avec($classe))
            ->whereBetween('date_expiration', [today()->toDateString(), today()->addDays(2)->toDateString()])->orderBy('date_expiration')->limit(20)->get()]);

        return [
            'parType' => $this->parType($requetes, $f, $this->drive($user, $f)),
            'drive' => \App\Support\CacheDrive::retenir('compte_accueil', $user->idsTypesAutorises(), $f, fn () => $this->drive($user, $f)->count()),
            'depot' => DocumentEntrant::whereIn('statut', ['nouveau', 'en_traitement'])->count(),
            'alertes' => $this->quota->alertes($types)->groupBy('autorisation_importation_id')->take(8),
            'recentes' => $recentes, 'expirent' => $expirent,
            'dernier_depot' => FichierArchive::where('nature', 'pdf')->max('updated_at'),
            'file_archivage' => $compter(fn ($q) => $q->emis()->whereNull('chemin_archive')->where('source', 'application')),
            'anomalies' => AnomalieRapprochement::whereNull('resolue_le')->count(),
        ];
    }

    /** Lignes affichées au plus par famille sur l'écran du jour (un jour de reprise du Drive peut en compter des milliers). */
    public const JOUR_LIMITE = 500;

    /**
     * Activité d'un jour : actes de coupe et de transport signés ce jour-là ou ajoutés ce jour-là (saisis, repris, ou lus
     * dans le Drive pour les transports), dans la portée de l'utilisateur, les plus récemment ajoutés d'abord.
     */
    public function jour(User $user, \Carbon\CarbonInterface $jour): array
    {
        $date = $jour->toDateString();
        $journee = [$jour->copy()->startOfDay(), $jour->copy()->endOfDay()];
        $duJour = fn (string $table) => fn ($w) => $w->where("$table.date_signature", $date)->orWhereBetween("$table.created_at", $journee);

        $coupes = AutorisationCoupe::dansPortee($user)->where($duJour('autorisations_coupe'));
        $saisis = Transport::dansPortee($user)->where($duJour('transports'));
        $types = $user->idsTypesAutorises();
        $drive = \App\Models\TransportHistorique::query()->where('transports_historiques.statut', 'retenu')
            ->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))->where($duJour('transports_historiques'));

        $compter = fn (callable $filtre) => $filtre(clone $coupes)->count() + $filtre(clone $saisis)->count();
        $transports = (clone $saisis)->with('type', 'operateur', 'dossierSource', 'lignes.produit', 'quittance')->latest('created_at')->latest('id')->limit(self::JOUR_LIMITE)->get()
            ->concat((clone $drive)->with('type', 'citees.coupe')->latest('created_at')->latest('id')->limit(self::JOUR_LIMITE)->get())
            ->sortByDesc(fn ($t) => $t->created_at)->take(self::JOUR_LIMITE)->values();

        return [
            'coupes' => (clone $coupes)->with('type', 'beneficiaire', 'essences.essence')->latest('created_at')->latest('id')->limit(self::JOUR_LIMITE)->get(),
            'transports' => $transports,
            'chiffres' => [
                'coupes' => (clone $coupes)->count(),
                'saisis' => (clone $saisis)->count(),
                'drive' => (clone $drive)->count(),
                'pieds' => (int) (clone $coupes)->emis()->sum('nb_pieds'),
                'volume' => (float) (clone $coupes)->emis()->sum('volume_m3'),
                'attente' => $compter(fn ($q) => $q->emis()->whereNull('dossier_valide')),
                'brouillons' => $compter(fn ($q) => $q->where('statut', 'brouillon')),
            ],
        ];
    }

    /**
     * Actes de transport lus dans le Drive, valides, dans la portée et sur la période : date de l'acte, ou de la pièce la
     * plus récente qu'il cite ; un acte sans aucune date compte pour son année quand la période couvre des années entières.
     */
    public function drive(User $user, array $f, bool $valides = true): \Illuminate\Database\Eloquent\Builder
    {
        $types = $user->idsTypesAutorises();
        $date = 'COALESCE(transports_historiques.date_signature, transports_historiques.date_reference)';
        $du = $f['du'] ?? null;
        $au = $f['au'] ?? null;
        $anneesEntieres = (! $du || substr($du, 5) === '01-01') && (! $au || substr($au, 5) === '12-31');

        return \App\Models\TransportHistorique::query()->where('transports_historiques.statut', 'retenu')->where('transports_historiques.valide', $valides)
            ->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))
            ->when(! empty($f['type']), fn ($q) => $q->where('type_transport_id', $f['type']))
            ->when($du || $au, fn ($q) => $q->where(function ($w) use ($date, $du, $au, $anneesEntieres) {
                $w->where(function ($d) use ($date, $du, $au) {
                    $d->whereRaw("$date IS NOT NULL");
                    if ($du) {
                        $d->whereRaw("$date >= ?", [$du]);
                    }
                    if ($au) {
                        $d->whereRaw("$date <= ?", [$au]);
                    }
                });
                if ($anneesEntieres) {
                    $w->orWhere(function ($d) use ($date, $du, $au) {
                        $d->whereRaw("$date IS NULL")->when($du, fn ($x) => $x->where('annee', '>=', (int) substr($du, 0, 4)))
                            ->when($au, fn ($x) => $x->where('annee', '<=', (int) substr($au, 0, 4)));
                    });
                }
            }));
    }

    /**
     * Validés, non validés et annulés : sur la période. En attente de décision et brouillons : ce qui reste à traiter.
     * Un type désactivé n'apparaît que s'il a des dossiers.
     */
    private function parType(array $requetes, array $f, ?\Illuminate\Database\Eloquent\Builder $drive = null): \Illuminate\Support\Collection
    {
        $dans = fn ($q, string $colonne) => $q->when(! empty($f['du']), fn ($w) => $w->whereDate($colonne, '>=', $f['du']))
            ->when(! empty($f['au']), fn ($w) => $w->whereDate($colonne, '<=', $f['au']));
        $chiffres = [];
        foreach ($requetes as $classe => $requete) {
            $colonne = $classe::COLONNE_TYPE;
            $transport = $classe === Transport::class;
            $tiers = $transport ? 'operateur_id' : 'beneficiaire_id';
            $sommes = $transport ? '' : ', SUM(nb_pieds) pieds, SUM(volume_m3) volume, SUM(superficie_ha) superficie';
            $grouper = fn ($q, string $select = 'COUNT(*) n') => $q->toBase()->groupBy($colonne)->selectRaw("$colonne as type_id, $select")->get()->keyBy('type_id');
            $lots = [
                'valides' => $grouper($dans((clone $requete)->valides(), 'date_signature'), "COUNT(*) n, COUNT(DISTINCT $tiers) tiers, MAX(date_signature) dernier$sommes"),
                'non_valides' => $grouper($dans((clone $requete)->emis()->where('dossier_valide', false), 'date_signature')),
                'annules' => $grouper($dans((clone $requete)->where('statut', 'annule'), 'annule_le')),
                'attente' => $grouper((clone $requete)->emis()->whereNull('dossier_valide')),
                'brouillons' => $grouper((clone $requete)->where('statut', 'brouillon')),
                'total' => $grouper(clone $requete),
            ];
            foreach ($lots as $cle => $lignes) {
                foreach ($lignes as $id => $l) {
                    $chiffres[$id][$cle] = $l;
                }
            }
        }
        // Actes de transport lus dans le Drive : ajoutés aux chiffres de leur type
        if ($drive && ($u = auth()->user())) {
            // Chiffres du Drive par type (validés, invalidés) : gardés en cache
            [$parTypeDrive, $invalides] = \App\Support\CacheDrive::retenir('par_type', $u->idsTypesAutorises(), $f, fn () => [
                (clone $drive)->toBase()->groupBy('type_transport_id')->selectRaw('type_transport_id as type_id, COUNT(*) n, COUNT(DISTINCT beneficiaire) tiers,
                    SUM(quantite_totale) quantite, MAX(COALESCE(date_signature, date_reference)) dernier')->get(),
                $this->drive($u, $f, false)->toBase()->groupBy('type_transport_id')->selectRaw('type_transport_id as type_id, COUNT(*) n')->pluck('n', 'type_id'),
            ]);
            foreach ($parTypeDrive as $l) {
                $chiffres[$l->type_id]['drive'] = $l;
            }
            foreach ($invalides as $id => $n) {
                $chiffres[$id]['drive_invalides'] = (int) $n;
            }
        }
        $produits = DB::table('lignes_transport as lt')->join('produits as p', 'p.id', '=', 'lt.produit_id')
            ->joinSub($dans((clone $requetes[Transport::class])->valides(), 'date_signature')->select('transports.id', 'transports.type_transport_id'), 't', 't.id', '=', 'lt.transport_id')
            ->where('lt.quantite', '>', 0)->groupBy('t.type_transport_id', 'p.libelle_court')
            ->selectRaw('t.type_transport_id as type_id, p.libelle_court as libelle, SUM(lt.quantite) as quantite')->get()->groupBy('type_id');
        $portee = auth()->user()?->idsTypesAutorises();

        return TypeAutorisation::when($portee !== null, fn ($q) => $q->whereIn('id', $portee))
            ->when(! empty($f['type']), fn ($q) => $q->where('id', $f['type']))->orderBy('libelle')->get()
            ->filter(fn ($t) => $t->actif || isset($chiffres[$t->id]))
            ->map(function ($t) use ($chiffres, $produits) {
                $c = $chiffres[$t->id] ?? [];
                $v = $c['valides'] ?? null;
                $dr = $c['drive'] ?? null;
                $p = $produits->get($t->id, collect())->sortByDesc('quantite');

                return [
                    'type' => $t, 'famille' => $t->famille->value, 'valides' => (int) ($v->n ?? 0) + (int) ($dr->n ?? 0),
                    'tiers' => (int) ($v->tiers ?? 0) + (int) ($dr->tiers ?? 0), 'dernier' => max($v->dernier ?? null, $dr->dernier ?? null),
                    'pieds' => (int) ($v->pieds ?? 0), 'volume' => (float) ($v->volume ?? 0), 'superficie' => (float) ($v->superficie ?? 0),
                    'quantite' => (int) $p->sum('quantite') + (int) ($dr->quantite ?? 0), 'produits' => $p->take(3)->values(),
                    'drive' => (int) ($dr->n ?? 0),
                    'attente' => (int) ($c['attente']->n ?? 0), 'brouillons' => (int) ($c['brouillons']->n ?? 0),
                    'non_valides' => (int) ($c['non_valides']->n ?? 0) + (int) ($c['drive_invalides'] ?? 0), 'annules' => (int) ($c['annules']->n ?? 0),
                    'total' => (int) ($c['total']->n ?? 0) + (int) ($dr->n ?? 0),
                ];
            })->sortByDesc(fn ($l) => [$l['valides'], $l['total']])->values();
    }

    /**
     * Actes de transport du Drive pour le tableau statistique, avec les mêmes filtres que les transports saisis
     * (opérateur = nom lu dans l'acte). Aucun quand un filtre ne peut pas s'appliquer à ces actes (produit du
     * référentiel, source de la donnée).
     */
    public function driveFiltre(User $user, array $f): ?\Illuminate\Database\Eloquent\Builder
    {
        if (! empty($f['produit']) || ! empty($f['source'])) {
            return null;
        }

        return $this->drive($user, $f)->when(! empty($f['operateur']),
            fn ($q) => $q->where('beneficiaire', \App\Repositories\DossierRepository::nomOperateur((string) $f['operateur'])));
    }

    /** Ajoute aux classements des transports saisis ceux des actes du Drive (même libellé = même ligne), les plus grands d'abord. */
    private static function fusionner($saisis, $drive, int $limite)
    {
        $lignes = [];
        foreach ([$saisis, $drive] as $liste) {
            foreach ($liste as $l) {
                $cle = mb_strtolower(trim($l->libelle));
                $lignes[$cle] ??= (object) ['id' => $l->id ?? null, 'libelle' => $l->libelle, 'nombre' => 0, 'quantite' => 0];
                $lignes[$cle]->nombre += (int) $l->nombre;
                $lignes[$cle]->quantite += (int) ($l->quantite ?? 0);
                $lignes[$cle]->id ??= $l->id ?? null;
            }
        }

        return collect($lignes)->sortByDesc('nombre')->take($limite)->values();
    }

    public function tableau(User $user, array $f): array
    {
        $drive = $this->driveFiltre($user, $f);
        $donnees = [
            'total' => $this->repo->base($user, $f)->count(),
            'produits' => $this->repo->parProduit($user, $f), 'mois' => $this->repo->parMois($user, $f),
            'operateurs' => $this->repo->operateurs($user, $f), 'itineraires' => $this->repo->itineraires($user, $f),
            'sources' => $this->repo->parSource($user, $f),
            'coupes' => $this->repo->coupes($user, $f),
            'drive' => 0,
        ];
        // Actes de transport lus dans le Drive : comptés avec les transports saisis
        if ($drive) {
            // Chiffres du Drive (compte, familles de produits, opérateurs, itinéraires) : gardés en cache
            $chiffresDrive = \App\Support\CacheDrive::retenir('tableau', $user->idsTypesAutorises(), $f, function () use ($drive) {
                $ids = (clone $drive)->select('transports_historiques.id');
                $familles = \App\Services\TransportsHistoriques\ExtracteurTransport::FAMILLES;

                return [
                    'drive' => (clone $drive)->count(),
                    'produitsDrive' => DB::table('produits_transport_historique as pth')->joinSub($ids, 'th', 'th.id', '=', 'pth.transport_historique_id')
                        ->groupBy('pth.famille')->selectRaw('pth.famille, SUM(pth.quantite) quantite, COUNT(*) nombre')->orderByDesc('quantite')->get()
                        ->map(fn ($l) => (object) ['libelle' => $familles[$l->famille] ?? \Illuminate\Support\Str::ucfirst($l->famille), 'quantite' => (int) round($l->quantite), 'nombre' => (int) $l->nombre])
                        ->groupBy('libelle')->map(fn ($g, $libelle) => (object) ['libelle' => $libelle, 'quantite' => $g->sum('quantite'), 'nombre' => $g->sum('nombre')])
                        ->sortByDesc('quantite')->values(),
                    'operateurs' => (clone $drive)->whereNotNull('beneficiaire')->where('beneficiaire', '!=', '')->toBase()
                        ->groupBy('beneficiaire')->selectRaw('beneficiaire as libelle, COUNT(*) nombre, SUM(nb_produits) quantite')->orderByDesc('nombre')->limit(10)->get(),
                    'itineraires' => (clone $drive)->whereNotNull('itineraire')->where('itineraire', '!=', '')->toBase()
                        ->groupBy('itineraire')->selectRaw('itineraire as libelle, COUNT(*) nombre')->orderByDesc('nombre')->limit(10)->get(),
                ];
            });
            $donnees['drive'] = $chiffresDrive['drive'];
            $donnees['total'] += $donnees['drive'];
            $donnees['produitsDrive'] = $chiffresDrive['produitsDrive'];
            $donnees['operateurs'] = self::fusionner($donnees['operateurs'], $chiffresDrive['operateurs'], 10);
            $donnees['itineraires'] = self::fusionner($donnees['itineraires'], $chiffresDrive['itineraires'], 10);
            $donnees['sources'] = $donnees['sources']->put('drive', $donnees['drive']);
            // Actes du Drive : autorisation de coupe ou d'importation citée, quittance citée
            $donnees['liens'] = \App\Support\CacheDrive::retenir('liens', $user->idsTypesAutorises(), $f, fn () => [
                'coupe' => (clone $drive)->whereHas('citees', fn ($c) => $c->where('nature', 'coupe'))->count(),
                'importation' => (clone $drive)->whereHas('citees', fn ($c) => $c->where('nature', 'importation'))->count(),
                'aucune' => (clone $drive)->whereDoesntHave('citees')->count(),
                'quittance' => (clone $drive)->whereNotNull('transports_historiques.quittance_numero')->count(),
            ]);
        }
        // Quotas des autorisations de coupe et d'importation citées par les transports (date de l'autorisation sur la période)
        $donnees['quotas'] = \App\Models\AutorisationCitee::dansPortee($user)
            ->when(! empty($f['du']), fn ($q) => $q->whereDate('date_autorisation', '>=', $f['du']))
            ->when(! empty($f['au']), fn ($q) => $q->whereDate('date_autorisation', '<=', $f['au']))
            ->when(! empty($f['type']), fn ($q) => $q->where('type_transport_id', $f['type']))
            ->toBase()->groupBy('nature', 'statut_quota')->selectRaw('nature, statut_quota, COUNT(*) n')->get()
            ->groupBy('nature')->map(fn ($l) => $l->pluck('n', 'statut_quota'));
        // Comparaison de deux périodes
        if (! empty($f['du2']) || ! empty($f['au2'])) {
            $g = array_merge($f, ['du' => $f['du2'] ?? null, 'au' => $f['au2'] ?? null]);
            $donnees['comparaison'] = ['total' => $this->repo->base($user, $g)->count()
                + ($drive ? \App\Support\CacheDrive::retenir('compte', $user->idsTypesAutorises(), $g, fn () => $this->driveFiltre($user, $g)->count()) : 0),
                'produits' => $this->repo->parProduit($user, $g)->keyBy('id')];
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
            'expires' => [['Numéro', 'Type', 'Signature', 'Expiration'], $this->periode(Transport::dansPortee($user)->valides(), 'date_expiration', $f)
                ->whereDate('date_expiration', '<', today())->with('type')->orderByDesc('date_expiration')->limit(5000)->get()
                ->map(fn ($t) => [$t->numero_complet, $t->type->libelle, Format::date($t->date_signature), Format::date($t->date_expiration)])],
            'delais' => [['Type', 'Autorisations', 'Délai moyen (minutes)', 'Délai maximal (minutes)'],
                DB::table('transports as t')->join('types_autorisation as y', 'y.id', '=', 't.type_transport_id')
                    ->whereNull('t.deleted_at')->whereIn('t.statut', ['valide', 'imprime'])->where('t.source', 'application')->where('t.dossier_valide', true)
                    ->when($ids !== null, fn ($q) => $q->whereIn('t.type_transport_id', $ids))
                    ->when(! empty($f['du']), fn ($q) => $q->whereDate('t.date_signature', '>=', $f['du']))
                    ->when(! empty($f['au']), fn ($q) => $q->whereDate('t.date_signature', '<=', $f['au']))
                    ->groupBy('y.libelle')->selectRaw('y.libelle, COUNT(*) n, AVG(TIMESTAMPDIFF(MINUTE, t.created_at, t.valide_le)) moyen, MAX(TIMESTAMPDIFF(MINUTE, t.created_at, t.valide_le)) maxi')
                    ->get()->map(fn ($l) => [$l->libelle, (int) $l->n, (int) round($l->moyen), (int) $l->maxi])],
            'par_prefecture' => $this->parPrefecture($user, $f),
            default => abort(404),
        };
    }

    /**
     * Reporting par préfecture sur la période : actes de coupe validés (pieds, volume, superficie), autorisations de
     * transport saisies (rattachées par leur direction préfectorale) et lues dans le Drive. Dernière ligne : les actes
     * dont la préfecture n'a pas été reconnue.
     */
    private function parPrefecture(User $user, array $f): array
    {
        $type = $f['type'] ?? null;
        $coupes = $this->periode(AutorisationCoupe::dansPortee($user)->valides()->when($type, fn ($q) => $q->where('type_autorisation_id', $type)), 'date_signature', $f)
            ->toBase()->groupBy('prefecture_id')
            ->selectRaw('prefecture_id as id, COUNT(*) n, SUM(nb_pieds) pieds, SUM(volume_m3) volume, SUM(superficie_ha) superficie')->get()->keyBy(fn ($l) => (int) $l->id);
        $saisis = $this->periode(Transport::dansPortee($user)->valides()->when($type, fn ($q) => $q->where('type_transport_id', $type)), 'date_signature', $f)
            ->toBase()->groupBy('prefecture_suivi_id')->selectRaw('prefecture_suivi_id as direction, COUNT(*) n')->pluck('n', 'direction');
        $drive = \App\Support\CacheDrive::retenir('par_prefecture', $user->idsTypesAutorises(), $f,
            fn () => $this->drive($user, $f)->toBase()->groupBy('prefecture_id')->selectRaw('prefecture_id as id, COUNT(*) n')->pluck('n', 'id'));

        $prefectures = \App\Models\Prefecture::with('direction')->when(! empty($f['region']), fn ($q) => $q->where('region', $f['region']))
            ->orderBy('region')->orderBy('nom')->get();
        $ligne = function (?string $region, string $nom, ?string $direction, $c, int $s, int $d) {
            return [$region ?? '—', $nom, $direction ?? '—', (int) ($c->n ?? 0), (int) ($c->pieds ?? 0), Format::nombre((float) ($c->volume ?? 0), 3),
                Format::nombre((float) ($c->superficie ?? 0), 2), $s, $d, $s + $d];
        };
        $lignes = $prefectures->map(fn ($p) => $ligne($p->region, $p->nom, $p->direction?->intitule, $coupes[$p->id] ?? null,
            $p->direction_id ? (int) ($saisis[$p->direction_id] ?? 0) : 0, (int) ($drive[$p->id] ?? 0)));
        if (empty($f['region'])) {
            $directionsLiees = $prefectures->pluck('direction_id')->filter()->all();
            $sansSaisis = (int) $saisis->reject(fn ($n, $dir) => $dir && in_array((int) $dir, $directionsLiees, true))->sum();
            $lignes->push($ligne(null, 'Préfecture non reconnue', null, $coupes[0] ?? null, $sansSaisis, (int) ($drive[''] ?? $drive[0] ?? 0)));
        }

        return [['Région', 'Préfecture', 'Direction préfectorale', 'Coupes validées', 'Pieds', 'Volume (m³)', 'Superficie (ha)',
            'Transports saisis', 'Transports lus dans le Drive', 'Total transports'], $lignes];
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
                    $t->operateur?->raison_sociale, $t->lignes->where('quantite', '>', 0)->map(fn ($l) => $l->quantite.' '.$l->produit->libelle_court)->implode(', '), $t->libelleEtat()]);
        }

        return AutorisationCoupe::where('type_autorisation_id', $type->id)->where('annee', $annee)->whereNotNull('numero_seq')
            ->with('beneficiaire', 'essences.essence')->orderBy('numero_seq')->get()->map(fn ($a) => [$a->numero_complet, Format::date($a->date_signature),
                $a->beneficiaire?->raison_sociale, $a->nb_pieds.' pieds : '.$a->essences->pluck('essence.nom_commun')->implode(', '), $a->libelleEtat()]);
    }

    public function sourcesOuvertes(): int
    {
        return AutorisationSource::where('statut', 'ouverte')->count();
    }
}
