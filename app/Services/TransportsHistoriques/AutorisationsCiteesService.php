<?php

namespace App\Services\TransportsHistoriques;

use App\Models\{AutorisationCitee, AutorisationCoupe, TransportHistorique};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reconstitue, à partir des autorisations de transport du Drive, les autorisations de coupe et d'importation qu'elles
 * citent, et le suivi de leur quota :
 *  - les transports qui citent le même numéro la même année (ou, sans numéro, la même date pour le même bénéficiaire)
 *    sont rattachés à la même autorisation ;
 *  - les transports qui indiquent la même « quantité totale » forment une série (un renouvellement ouvre une nouvelle
 *    série) ; quantité autorisée : somme des totaux des séries ; quantité transportée : cumul le plus élevé
 *    écrit dans les transports valides de chaque série (« déjà transporté » + quantité de l'acte), ou à défaut somme des
 *    quantités ; restant : somme des restants indiqués par le dernier transport de chaque série ;
 *  - quota dépassé si une série a transporté plus que son total, atteint si toutes sont épuisées ;
 *  - un transport qui cite deux autorisations compte pour chacune ; un transport recopié (même position dans la série)
 *    ne compte qu'une fois.
 * Relève aussi la quittance citée par chaque transport et le sous-dossier du Drive qui donne son type de dossier.
 * Une autorisation de coupe citée est rattachée à l'acte de coupe de l'application du même bénéficiaire signé à une
 * date proche (au plus ECART_MAX jours), quand il est seul dans ce cas.
 */
class AutorisationsCiteesService
{
    public const NATURES = ['coupe', 'importation'];

    public const ECART_MAX = 30;

    /** Clé de regroupement : nature, numéro normalisé (zéros de tête, séparateurs) et année ; sinon date et bénéficiaire. */
    public static function cle(string $nature, ?string $numero, ?string $date, ?string $beneficiaire): ?string
    {
        $n = strtoupper(preg_replace('/\s+/u', '', (string) $numero));
        $n = preg_replace('#[\-\\\\.]+#', '/', $n);
        $n = preg_replace('#/+#', '/', trim($n, '/'));
        $n = preg_replace('/^0+(?=\d)/', '', $n);
        if ($n !== '') {
            return mb_substr("$nature|$n|".($date ? substr($date, 0, 4) : '?'), 0, 191);
        }
        $nom = implode(' ', CoupeLiee::motsDuNom($beneficiaire));

        return $date && $nom !== '' ? mb_substr("$nature|SN|$date|$nom", 0, 191) : null;
    }

    /** Sous-dossier du Drive d'un fichier : « TRANSPORT 2014 - 2015/Transport EXO/x.docx » → « Transport EXO ». */
    public static function dossierDrive(string $chemin): string
    {
        $parties = explode('/', $chemin);

        return mb_substr(count($parties) > 2 ? $parties[1] : $parties[0], 0, 191);
    }

    /** Recalcule tout : quittances, sous-dossiers, autorisations citées et rattachements. Rend le nombre d'autorisations. */
    public function reconstituer(): int
    {
        $groupes = [];
        $liens = [];
        TransportHistorique::where('transports_historiques.statut', 'retenu')
            ->join('fichiers_transport_historique as f', 'f.id', '=', 'transports_historiques.fichier_id')
            ->select('transports_historiques.id', 'transports_historiques.pieces', 'transports_historiques.beneficiaire', 'transports_historiques.type_transport_id',
                'transports_historiques.quittance_numero', 'transports_historiques.quittance_date', 'transports_historiques.dossier_drive', 'f.chemin')
            ->chunkById(2000, function ($actes) use (&$groupes, &$liens) {
                $modifs = [];
                foreach ($actes as $a) {
                    $pieces = collect($a->pieces ?? []);
                    // Quittance citée (la première qui porte un numéro) et sous-dossier du Drive
                    $q = $pieces->first(fn ($p) => ($p['nature'] ?? null) === 'quittance' && ! empty($p['numero']));
                    $maj = array_filter([
                        'quittance_numero' => $q ? mb_substr($q['numero'], 0, 80) : null, 'quittance_date' => $q['date'] ?? null,
                        'dossier_drive' => self::dossierDrive($a->chemin),
                    ], fn ($v, $k) => $v !== ($k === 'quittance_date' ? $a->quittance_date?->toDateString() : $a->{$k}), ARRAY_FILTER_USE_BOTH);
                    if ($maj) {
                        $modifs[$a->id] = ['quittance_numero' => $q ? mb_substr($q['numero'], 0, 80) : null, 'quittance_date' => $q['date'] ?? null,
                            'dossier_drive' => self::dossierDrive($a->chemin)];
                    }
                    foreach ($pieces->filter(fn ($p) => in_array($p['nature'] ?? null, self::NATURES, true)) as $p) {
                        $cle = self::cle($p['nature'], $p['numero'] ?? null, $p['date'] ?? null, $a->beneficiaire);
                        if ($cle === null) {
                            continue;
                        }
                        $g = &$groupes[$cle];
                        $g ??= ['nature' => $p['nature'], 'numeros' => [], 'dates' => [], 'noms' => [], 'types' => []];
                        if (! empty($p['numero'])) {
                            $g['numeros'][$p['numero']] = ($g['numeros'][$p['numero']] ?? 0) + 1;
                        }
                        if (! empty($p['date'])) {
                            $g['dates'][$p['date']] = ($g['dates'][$p['date']] ?? 0) + 1;
                        }
                        if ($a->beneficiaire) {
                            $g['noms'][$a->beneficiaire] = ($g['noms'][$a->beneficiaire] ?? 0) + 1;
                        }
                        if ($a->type_transport_id) {
                            $g['types'][$a->type_transport_id] = ($g['types'][$a->type_transport_id] ?? 0) + 1;
                        }
                        unset($g);
                        $liens[$cle][$a->id] = true;
                    }
                }
                self::majEnMasse('transports_historiques', $modifs);
            }, 'transports_historiques.id', 'id');

        $plusFrequent = fn (array $comptes) => $comptes ? array_search(max($comptes), $comptes, true) : null;
        DB::transaction(function () use ($groupes, $liens, $plusFrequent) {
            $existantes = AutorisationCitee::get(['id', 'cle', 'nature', 'numero', 'date_autorisation', 'annee', 'beneficiaire', 'type_transport_id'])->keyBy('cle');
            $ids = $existantes->map->id;
            $modifs = $nouvelles = [];
            foreach ($groupes as $cle => $g) {
                $date = $plusFrequent($g['dates']);
                $valeurs = ['nature' => $g['nature'], 'numero' => ($n = $plusFrequent($g['numeros'])) ? mb_substr($n, 0, 80) : null, 'date_autorisation' => $date,
                    'annee' => $date ? (int) substr($date, 0, 4) : null, 'beneficiaire' => ($b = $plusFrequent($g['noms'])) ? mb_substr($b, 0, 255) : null,
                    'type_transport_id' => $plusFrequent($g['types'])];
                if ($e = $existantes->get($cle)) {
                    $actuel = ['nature' => $e->nature, 'numero' => $e->numero, 'date_autorisation' => $e->date_autorisation?->toDateString(),
                        'annee' => $e->annee, 'beneficiaire' => $e->beneficiaire, 'type_transport_id' => $e->type_transport_id];
                    if ($actuel != $valeurs) {
                        $modifs[$e->id] = $valeurs;
                    }
                } else {
                    $nouvelles[] = $valeurs + ['cle' => $cle, 'statut_quota' => 'inconnu', 'created_at' => now(), 'updated_at' => now()];
                }
            }
            self::majEnMasse('autorisations_citees', $modifs);
            foreach (array_chunk($nouvelles, 1000) as $lot) {
                DB::table('autorisations_citees')->insert($lot);
            }
            if ($nouvelles) {
                $ids = AutorisationCitee::pluck('id', 'cle');
            }
            // Autorisations qui ne sont plus citées par aucun transport
            $perimees = $ids->keys()->diff(array_keys($groupes));
            foreach ($perimees->chunk(1000) as $lot) {
                AutorisationCitee::whereIn('cle', $lot->all())->delete();
            }
            DB::table('transport_autorisation_citee')->delete();
            $lignes = [];
            foreach ($liens as $cle => $actes) {
                foreach (array_keys($actes) as $acte) {
                    $lignes[] = ['transport_historique_id' => $acte, 'autorisation_citee_id' => $ids[$cle]];
                    if (count($lignes) === 2000) {
                        DB::table('transport_autorisation_citee')->insert($lignes);
                        $lignes = [];
                    }
                }
            }
            $lignes && DB::table('transport_autorisation_citee')->insert($lignes);
        });

        $this->rattacherCoupes();
        $this->recalculer();
        \App\Support\CacheDrive::oublier();

        return count($groupes);
    }

    /** Quantités, quota, dates et quittances des autorisations citées (toutes, ou celles données). */
    public function recalculer(?array $ids = null): void
    {
        AutorisationCitee::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->select('id')->chunkById(500, function ($lot) {
            $actes = DB::table('transport_autorisation_citee as l')->join('transports_historiques as t', 't.id', '=', 'l.transport_historique_id')
                ->whereIn('l.autorisation_citee_id', $lot->pluck('id'))->where('t.statut', 'retenu')
                ->select('l.autorisation_citee_id', 't.id', 't.valide', 't.date_signature', 't.date_reference', 't.quantite_totale', 't.quantite_deja', 't.quantite_transportee',
                    't.quantite_restante', 't.nb_produits', 't.quittance_numero', 't.quittance_date')
                ->get()->groupBy('autorisation_citee_id');
            $modifs = [];
            foreach ($lot as $citee) {
                $liste = $actes->get($citee->id, collect());
                // Un même transport recopié plusieurs fois (même série, même « déjà transporté », même quantité) compte une fois
                $valides = $liste->where('valide', true)
                    ->unique(fn ($t) => $t->quantite_totale && $t->quantite_deja !== null ? "{$t->quantite_totale}|{$t->quantite_deja}|{$t->quantite_transportee}" : "acte{$t->id}");
                $date = fn ($t) => $t->date_signature ?? $t->date_reference;
                $recent = $valides->sortBy(fn ($t) => [$date($t) ?? '0000', $t->id])->last();
                // Quota par série : les transports qui indiquent la même « quantité totale » forment une série (un
                // renouvellement ouvre une nouvelle série) ; le restant de chaque série est celui de son dernier transport
                $quantite = fn ($t) => (int) ($t->quantite_transportee ?? $t->nb_produits ?? 0);
                $series = $valides->filter(fn ($t) => $t->quantite_totale > 0)->groupBy('quantite_totale')->map(function ($serie, $total) use ($date, $quantite) {
                    $dernier = $serie->sortBy(fn ($t) => [$date($t) ?? '0000', $t->id])->last();

                    // Cumul écrit dans les documents (« déjà transporté » + quantité de l'acte) ; à défaut, somme des quantités
                    $cumuls = $serie->filter(fn ($t) => $t->quantite_deja !== null)->map(fn ($t) => (int) $t->quantite_deja + $quantite($t));
                    $transporte = $cumuls->isNotEmpty() ? (int) $cumuls->max() : (int) $serie->sum($quantite);

                    return ['total' => (int) $total, 'transporte' => $transporte, 'restant' => $dernier->quantite_restante];
                });
                $autorisee = $series->isNotEmpty() ? $series->sum('total') : null;
                $transportee = (int) $series->sum('transporte') + (int) $valides->filter(fn ($t) => ! ($t->quantite_totale > 0))->sum($quantite);
                $restante = $series->isNotEmpty() && $series->every(fn ($x) => $x['restant'] !== null) ? (int) $series->sum('restant') : $recent?->quantite_restante;
                $statut = match (true) {
                    $series->isEmpty() => 'inconnu',
                    $series->contains(fn ($x) => $x['transporte'] > $x['total']) => 'depasse',
                    $series->every(fn ($x) => $x['transporte'] === $x['total'] || $x['restant'] === 0) => 'atteint',
                    default => 'non_atteint',
                };
                $dates = $valides->map($date)->filter()->sort()->values();
                $quittances = $valides->filter(fn ($t) => $t->quittance_numero)->map(fn ($t) => ['numero' => $t->quittance_numero, 'date' => $t->quittance_date])
                    ->unique('numero')->sortBy('date')->take(200)->values()->all();
                $modifs[$citee->id] = [
                    'quantite_autorisee' => $autorisee, 'quantite_transportee' => $transportee, 'quantite_restante' => $restante,
                    'statut_quota' => $statut, 'nb_transports' => $valides->count(),
                    'premier_transport' => $dates->first(), 'dernier_transport' => $dates->last(),
                    'quittances' => $quittances ? json_encode($quittances, JSON_UNESCAPED_UNICODE) : null,
                ];
            }
            self::majEnMasse('autorisations_citees', $modifs);
        });
    }

    /** Rattache chaque autorisation de coupe citée à l'acte de coupe de l'application correspondant, s'il est seul. */
    public function rattacherCoupes(): void
    {
        $coupes = AutorisationCoupe::with('beneficiaire:id,raison_sociale')->whereNotNull('date_signature')
            ->get(['id', 'beneficiaire_id', 'date_signature'])
            ->map(fn ($c) => ['id' => $c->id, 'date' => $c->date_signature, 'mots' => CoupeLiee::motsDuNom($c->beneficiaire?->raison_sociale)])
            ->filter(fn ($c) => $c['mots'])->groupBy(fn ($c) => $c['date']->toDateString());

        AutorisationCitee::where('nature', 'coupe')->select('id', 'date_autorisation', 'beneficiaire', 'autorisation_coupe_id', 'ecart_jours')
            ->chunkById(1000, function ($citees) use ($coupes) {
                $modifs = [];
                foreach ($citees as $c) {
                    [$coupe, $ecart] = [null, null];
                    $mots = CoupeLiee::motsDuNom($c->beneficiaire);
                    if ($c->date_autorisation && $mots) {
                        // Le plus petit écart de dates où un seul acte du même bénéficiaire est trouvé
                        for ($e = 0; $e <= self::ECART_MAX && ! $coupe; $e++) {
                            $jours = $e === 0 ? [0] : [-$e, $e];
                            $trouves = collect($jours)->flatMap(fn ($j) => $coupes->get($c->date_autorisation->copy()->addDays($j)->toDateString(), collect()))
                                ->filter(fn ($x) => CoupeLiee::correspondent($mots, $x['mots']));
                            if ($trouves->count() === 1) {
                                [$coupe, $ecart] = [$trouves->first()['id'], $e];
                            } elseif ($trouves->count() > 1) {
                                break; // plusieurs actes possibles : rien n'est rattaché
                            }
                        }
                    }
                    if ($coupe !== $c->autorisation_coupe_id || $ecart !== $c->ecart_jours) {
                        $modifs[$c->id] = ['autorisation_coupe_id' => $coupe, 'ecart_jours' => $ecart];
                    }
                }
                self::majEnMasse('autorisations_citees', $modifs);
            });
    }

    /**
     * Met à jour plusieurs lignes en une requête : [id => [colonne => valeur]] (toutes les lignes ont les mêmes colonnes).
     */
    private static function majEnMasse(string $table, array $lignes): void
    {
        foreach (array_chunk($lignes, 500, true) as $lot) {
            $colonnes = array_keys(reset($lot));
            $sets = [];
            $valeurs = [];
            foreach ($colonnes as $col) {
                $cas = [];
                foreach ($lot as $id => $l) {
                    $cas[] = 'WHEN ? THEN ?';
                    array_push($valeurs, $id, $l[$col]);
                }
                $sets[] = "`$col` = CASE `id` ".implode(' ', $cas).' END';
            }
            $ids = array_keys($lot);
            DB::update("UPDATE `$table` SET ".implode(', ', $sets).', `updated_at` = ? WHERE `id` IN ('.implode(',', array_fill(0, count($ids), '?')).')',
                [...$valeurs, now(), ...$ids]);
        }
    }

    /** Autorisations citées par un transport (pour recalculer leur quota après une invalidation). */
    public function idsPour(TransportHistorique $acte): array
    {
        return DB::table('transport_autorisation_citee')->where('transport_historique_id', $acte->id)->pluck('autorisation_citee_id')->all();
    }

    public static function libelleDossier(?string $dossier): string
    {
        return $dossier ? Str::of($dossier)->squish()->toString() : 'Sans dossier';
    }
}
