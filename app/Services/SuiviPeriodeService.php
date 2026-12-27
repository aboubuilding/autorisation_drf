<?php

namespace App\Services;

use App\Models\{AutorisationCoupe, Transport, User};
use App\Support\Format;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Ce qui a été fait sur une période (semaine, mois, année…) : activité, évolution et journal des dossiers. */
class SuiviPeriodeService
{
    public const PERIODES = ['jour' => 'Aujourd’hui', 'semaine' => 'Cette semaine', 'mois' => 'Ce mois', 'annee' => 'Cette année', 'tout' => 'Tout', 'perso' => 'Dates au choix'];

    private const MOIS_COURTS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    /** Opérations suivies, de la plus avancée à la première (départage à heure égale). */
    private const OPERATIONS = ['annule_le' => 'Annulé', 'derniere_impression_le' => 'Imprimé', 'valide_le' => 'Établi', 'created_at' => 'Saisi'];

    /** Filtres complétés des bornes de la période et de la période précédente, avec leurs libellés. */
    public function periode(array $f): array
    {
        $code = $f['periode'] ?? (empty($f['du']) && empty($f['au']) ? 'annee' : 'perso');
        $code = isset(self::PERIODES[$code]) ? $code : 'annee';
        $f['periode'] = $code;
        if ($code === 'perso') {
            return $f + ['libelle' => $this->entre($f['du'] ?? null, $f['au'] ?? null), 'libelle_precedent' => $this->entre($f['du2'] ?? null, $f['au2'] ?? null)];
        }
        unset($f['du'], $f['au'], $f['du2'], $f['au2']);
        if ($code === 'tout') {
            return $f + ['libelle' => 'Depuis le début', 'libelle_precedent' => null];
        }
        [$debut, $fin, $avant] = match ($code) {
            'jour' => [today(), today(), today()->subDay()],
            'semaine' => [today()->startOfWeek(), today()->endOfWeek(), today()->startOfWeek()->subWeek()],
            'mois' => [today()->startOfMonth(), today()->endOfMonth(), today()->startOfMonth()->subMonth()],
            default => [today()->startOfYear(), today()->endOfYear(), today()->startOfYear()->subYear()],
        };
        $finAvant = $debut->copy()->subDay();

        return $f + [
            'du' => $debut->toDateString(), 'au' => $fin->toDateString(), 'du2' => $avant->toDateString(), 'au2' => $finAvant->toDateString(),
            'libelle' => match ($code) {
                'jour' => 'Aujourd’hui, '.Format::dateLongue($debut), 'semaine' => 'Semaine '.$this->entre($debut, $fin), 'mois' => ucfirst(Format::mois($debut->month)).' '.$debut->year, default => 'Année '.$debut->year,
            },
            'libelle_precedent' => match ($code) {
                'jour' => 'la veille', 'semaine' => 'la semaine précédente', 'mois' => Format::mois($avant->month).' '.$avant->year, default => (string) $avant->year,
            },
        ];
    }

    private function entre(mixed $du, mixed $au): ?string
    {
        return match (true) {
            (bool) $du && (bool) $au => 'du '.Format::dateLongue($du).' au '.Format::dateLongue($au),
            (bool) $du => 'depuis le '.Format::dateLongue($du),
            (bool) $au => 'jusqu’au '.Format::dateLongue($au),
            default => null,
        };
    }

    /** Dossiers de la portée, filtres hors dates. Le filtre produit ne concerne que les transports. */
    private function requetes(User $user, array $f): array
    {
        $transports = Transport::dansPortee($user)
            ->when(! empty($f['type']), fn ($q) => $q->where('type_transport_id', $f['type']))
            ->when(! empty($f['operateur']), fn ($q) => $q->where('operateur_id', $f['operateur']))
            ->when(! empty($f['source']), fn ($q) => $q->where('source', $f['source']))
            ->when(! empty($f['produit']), fn ($q) => $q->whereHas('lignes', fn ($l) => $l->where('produit_id', $f['produit'])->where('quantite', '>', 0)));
        $coupes = AutorisationCoupe::dansPortee($user)
            ->when(! empty($f['type']), fn ($q) => $q->where('type_autorisation_id', $f['type']))
            ->when(! empty($f['operateur']), fn ($q) => $q->where('beneficiaire_id', $f['operateur']))
            ->when(! empty($f['source']), fn ($q) => $q->where('source', $f['source']))
            ->when(! empty($f['produit']), fn ($q) => $q->whereRaw('1 = 0'));

        return ['transport' => $transports, 'coupe' => $coupes];
    }

    /**
     * Une ligne par dossier ayant connu une opération pendant la période (dates de travail, non de signature).
     *
     * @return Collection<int, array{famille: string, id: int, date: Carbon, operation: string, faites: string[]}>
     */
    public function operations(User $user, array $f): Collection
    {
        $debut = empty($f['du']) ? null : Carbon::parse($f['du'])->startOfDay();
        $fin = empty($f['au']) ? null : Carbon::parse($f['au'])->endOfDay();
        $lignes = collect();
        foreach ($this->requetes($user, $f) as $famille => $q) {
            foreach ($q->toBase()->get(['id', 'source', 'statut', ...array_keys(self::OPERATIONS)]) as $d) {
                $faites = [];
                $derniere = null;
                foreach (self::OPERATIONS as $colonne => $libelle) {
                    if (! $d->$colonne || ($colonne === 'valide_le' && $d->statut === 'brouillon')) {
                        continue;
                    }
                    $date = Carbon::parse($d->$colonne);
                    if (($debut && $date->lt($debut)) || ($fin && $date->gt($fin))) {
                        continue;
                    }
                    $libelle = $colonne === 'created_at' && $d->source === 'importe' ? 'Repris' : $libelle;
                    $faites[] = $libelle;
                    if ($derniere === null || $date->gt($derniere['date'])) {
                        $derniere = ['date' => $date, 'operation' => $libelle];
                    }
                }
                if ($derniere) {
                    $lignes->push(['famille' => $famille, 'id' => (int) $d->id, 'faites' => $faites] + $derniere);
                }
            }
        }

        return $lignes->sortBy([['date', 'desc'], ['id', 'desc']])->values();
    }

    /** Page du journal, avec les dossiers chargés. */
    public function journal(Collection $operations, int $page, string $url, array $parametres, int $parPage = 15): LengthAwarePaginator
    {
        $tranche = $operations->forPage($page, $parPage)->values();
        $charger = fn (string $classe, string $famille, string $tiers) => $classe::with('type', $tiers)
            ->whereIn('id', $tranche->where('famille', $famille)->pluck('id'))->get()->keyBy('id');
        $dossiers = ['transport' => $charger(Transport::class, 'transport', 'operateur'), 'coupe' => $charger(AutorisationCoupe::class, 'coupe', 'beneficiaire')];

        return new LengthAwarePaginator($tranche->map(fn ($l) => $l + ['dossier' => $dossiers[$l['famille']][$l['id']]]),
            $operations->count(), $parPage, $page, ['path' => $url, 'query' => $parametres]);
    }

    /** Compteurs de la période : travail effectué, puis suites à donner sur les actes signés pendant la période. */
    public function activite(Collection $operations, User $user, array $f): array
    {
        $compter = fn (string $libelle) => $operations->filter(fn ($l) => in_array($libelle, $l['faites'], true))->count();
        $emis = fn (?bool $decision) => collect($this->requetes($user, $f))->sum(fn ($q) => $q->emis()->where('dossier_valide', $decision)
            ->when(! empty($f['du']), fn ($w) => $w->whereDate('date_signature', '>=', $f['du']))
            ->when(! empty($f['au']), fn ($w) => $w->whereDate('date_signature', '<=', $f['au']))->count());

        return [
            'saisis' => $compter('Saisi'), 'repris' => $compter('Repris'), 'etablis' => $compter('Établi'),
            'imprimes' => $compter('Imprimé'), 'annules' => $compter('Annulé'), 'en_attente' => $emis(null), 'non_valides' => $emis(false),
        ];
    }

    /** Actes validés par jour (périodes courtes) ou par mois, les deux familles, selon la date de signature. */
    public function evolution(User $user, array $f): array
    {
        // Nombre d'actes par jour (date => nombre), compté par MySQL
        $parJourDe = fn ($q, string $date) => $q->toBase()->selectRaw("DATE($date) as d, COUNT(*) as n")->groupByRaw("DATE($date)")
            ->pluck('n', 'd')->map(fn ($n) => (int) $n);
        $dates = [];
        foreach ($this->requetes($user, $f) as $famille => $q) {
            $dates[$famille] = $parJourDe($q->valides()->whereNotNull('date_signature')
                ->when(! empty($f['du']), fn ($w) => $w->whereDate('date_signature', '>=', $f['du']))
                ->when(! empty($f['au']), fn ($w) => $w->whereDate('date_signature', '<=', $f['au'])), 'date_signature');
        }
        // Actes de transport du Drive : courbe d'après la date de l'acte (ou de la pièce citée) ; ceux qui ne portent
        // qu'une année entrent dans le total sans pouvoir être placés sur la courbe. Chiffres gardés en cache.
        $sansDate = 0;
        if ($drive = app(StatistiqueService::class)->driveFiltre($user, $f)) {
            [$datees, $sansDate] = \App\Support\CacheDrive::retenir('evolution', $user->idsTypesAutorises(), $f, function () use ($drive, $parJourDe) {
                $date = 'COALESCE(transports_historiques.date_signature, transports_historiques.date_reference)';
                $datees = $parJourDe((clone $drive)->whereRaw("$date IS NOT NULL"), $date);

                return [$datees, (clone $drive)->count() - $datees->sum()];
            });
            foreach ($datees as $jour => $n) {
                $dates['transport'][$jour] = ($dates['transport'][$jour] ?? 0) + $n;
            }
        }
        $toutes = $dates['transport']->keys()->concat($dates['coupe']->keys())->sort()->values();
        $debut = Carbon::parse($f['du'] ?? $toutes->first() ?? today());
        $fin = Carbon::parse($f['au'] ?? $toutes->last() ?? today());
        $parJour = $debut->diffInDays($fin) <= 62;
        // Au-delà de dix ans (actes anciens du Drive), un point par année
        $parAnnee = ! $parJour && $debut->copy()->startOfMonth()->diffInMonths($fin) > 120;
        $taille = $parJour ? 10 : ($parAnnee ? 4 : 7);
        $cles = [];
        if ($parAnnee) {
            for ($a = $debut->year; $a <= $fin->year; $a++) {
                $cles[(string) $a] = (string) $a;
            }
        }
        for ($d = $parJour ? $debut->copy() : $debut->copy()->startOfMonth(); ! $parAnnee && $d->lte($fin) && count($cles) < 120; $parJour ? $d->addDay() : $d->addMonth()) {
            $cles[substr($d->toDateString(), 0, $taille)] = $parJour ? $d->format('d/m')
                : self::MOIS_COURTS[$d->month - 1].($debut->year === $fin->year ? '' : ' '.$d->year);
        }
        $serie = function (Collection $parJour) use ($cles, $taille) {
            $nombres = [];
            foreach ($parJour as $jour => $n) {
                $nombres[substr($jour, 0, $taille)] = ($nombres[substr($jour, 0, $taille)] ?? 0) + $n;
            }

            return array_map(fn ($c) => (int) ($nombres[$c] ?? 0), array_keys($cles));
        };

        return [
            'pas' => $parJour ? 'jour' : ($parAnnee ? 'année' : 'mois'), 'categories' => array_values($cles),
            'series' => [['name' => 'Transport', 'data' => $serie($dates['transport'])], ['name' => 'Coupe et dégagement', 'data' => $serie($dates['coupe'])]],
            'totaux' => ['transport' => $dates['transport']->sum() + $sansDate, 'coupe' => $dates['coupe']->sum()],
            'sans_date' => $sansDate,
        ];
    }

    /** Nombre d'actes validés de la période précédente (null s'il n'y a rien à comparer). */
    public function precedent(User $user, array $f): ?int
    {
        if (empty($f['du2']) && empty($f['au2'])) {
            return null;
        }

        $g = array_merge($f, ['du' => $f['du2'] ?? null, 'au' => $f['au2'] ?? null]);

        return collect($this->requetes($user, $f))->sum(fn ($q) => $q->valides()
            ->when(! empty($f['du2']), fn ($w) => $w->whereDate('date_signature', '>=', $f['du2']))
            ->when(! empty($f['au2']), fn ($w) => $w->whereDate('date_signature', '<=', $f['au2']))->count())
            + (($drive = app(StatistiqueService::class)->driveFiltre($user, $g))
                ? \App\Support\CacheDrive::retenir('compte', $user->idsTypesAutorises(), $g, fn () => $drive->count()) : 0);
    }
}
