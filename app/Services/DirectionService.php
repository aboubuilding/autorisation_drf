<?php

namespace App\Services;

use App\Enums\NatureStructure;
use App\Models\{AutorisationCoupe, Prefecture, StructureSuivi, TransportHistorique};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Directions préfectorales de l'environnement (second cahier, §8) : rattachement des actes de coupe à la direction
 * de leur préfecture. La préfecture citée dans un acte n'est reconnue que si elle commence par le nom d'une
 * préfecture du référentiel des préfectures (initialisé depuis config drf.prefectures) : le reste du texte lu n'est jamais repris. Les
 * directions manquantes sont créées sous l'intitulé « Direction préfectorale de … » (responsable et coordonnées à
 * compléter dans les référentiels).
 */
class DirectionService
{
    private ?Collection $directions = null;

    /** Préfectures du référentiel : [nom => id], la plus longue clé d'abord. */
    private static ?Collection $referentiel = null;

    public static function oublier(): void
    {
        self::$referentiel = null;
    }

    private static function referentiel(): Collection
    {
        return self::$referentiel ??= Prefecture::orderBy('nom')->pluck('id', 'nom')
            ->whenEmpty(fn () => collect(config('drf.prefectures', []))->map(fn () => null))
            ->sortByDesc(fn ($id, $nom) => strlen(self::cle($nom)));
    }

    /** Identifiant de la préfecture citée, ou null. */
    public static function prefectureId(?string $texte): ?int
    {
        $nom = self::prefecture($texte);

        return $nom ? self::referentiel()[$nom] : null;
    }

    private static function cle(?string $texte): string
    {
        $t = str_replace('’', "'", trim((string) $texte));
        $t = preg_replace("/^(préfecture\\s+)?(de\\s+la\\s+|de\\s+l'|du\\s+|des\\s+|de\\s+|d'|l'|la\\s+|le\\s+)/iu", '', $t);

        return preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($t)));
    }

    /** Nom officiel de la préfecture citée (« l’Agou région des Plateaux » → « Agou »), ou null. */
    public static function prefecture(?string $texte): ?string
    {
        $cle = self::cle($texte);
        if ($cle === '') {
            return null;
        }
        return self::referentiel()->keys()->first(fn ($p) => str_starts_with($cle, self::cle($p)));
    }

    /** Direction préfectorale active de la préfecture citée, si elle existe. */
    public function pour(?string $texte): ?StructureSuivi
    {
        $nom = self::prefecture($texte);
        if (! $nom) {
            return null;
        }
        $this->directions ??= StructureSuivi::where('nature', NatureStructure::DirectionPrefectorale->value)->where('actif', true)->get()
            ->keyBy(fn ($s) => self::prefecture($s->prefecture) ?? '');

        return $this->directions[$nom] ?? null;
    }

    /**
     * Crée les directions manquantes pour les préfectures officielles citées dans les actes de coupe, puis rattache
     * les actes qui n'ont pas de direction.
     *
     * @return array{creees: int, rattachees: int}
     */
    public function completer(): array
    {
        $creees = 0;
        $citees = AutorisationCoupe::whereNotNull('prefecture')->distinct()->pluck('prefecture')
            ->map(fn ($p) => self::prefecture($p))->filter()->unique();
        foreach ($citees as $nom) {
            if ($this->pour($nom)) {
                continue;
            }
            $prefecture = Prefecture::where('nom', $nom)->first();
            $direction = StructureSuivi::create(['nature' => NatureStructure::DirectionPrefectorale->value, 'intitule' => 'Direction préfectorale '.self::de($nom),
                'prefecture' => $nom, 'region' => $prefecture?->region ?? config("drf.prefectures.$nom"), 'actif' => true]);
            $prefecture?->direction_id ?: $prefecture?->update(['direction_id' => $direction->id]);
            $creees++;
            $this->directions = null;
        }

        return ['creees' => $creees, 'rattachees' => $this->rattacher()];
    }

    /** « de l’Avé », « du Golfe », « des Lacs », « de Wawa ». */
    public static function de(string $nom): string
    {
        return match ($nom) {
            'Golfe' => 'du Golfe', 'Lacs' => 'des Lacs',
            default => (preg_match('/^[aeiouàâéèêîôû]/iu', $nom) ? 'de l’' : 'de ').$nom,
        };
    }

    /** Rattache les actes de coupe sans direction à celle de leur préfecture. */
    public function rattacher(): int
    {
        $n = 0;
        AutorisationCoupe::whereNull('direction_id')->whereNotNull('prefecture')->select(['id', 'prefecture'])
            ->chunkById(500, function ($lot) use (&$n) {
                foreach ($lot->groupBy(fn ($c) => $this->pour($c->prefecture)?->id) as $direction => $coupes) {
                    if ($direction) {
                        $n += AutorisationCoupe::whereIn('id', $coupes->pluck('id'))->update(['direction_id' => $direction]);
                    }
                }
            });

        return $n;
    }

    /**
     * Rattache à leur préfecture les actes de coupe et les actes de transport lus dans le Drive qui n'en ont pas,
     * d'après la préfecture lue (ou, pour une coupe, sa direction préfectorale).
     *
     * @return array{coupes: int, transports: int}
     */
    public function rattacherPrefectures(): array
    {
        self::oublier();
        $n = ['coupes' => 0, 'transports' => 0];
        foreach (['coupes' => AutorisationCoupe::class, 'transports' => TransportHistorique::class] as $cle => $modele) {
            $table = (new $modele)->getTable();
            DB::table($table)->whereNull('prefecture_id')->whereNotNull('prefecture')->distinct()->orderBy('prefecture')->pluck('prefecture')
                ->chunk(500)->each(function ($textes) use ($table, $cle, &$n) {
                    foreach ($textes->groupBy(fn ($t) => self::prefectureId($t)) as $id => $lot) {
                        if ($id) {
                            $n[$cle] += DB::table($table)->whereNull('prefecture_id')->whereIn('prefecture', $lot->all())->update(['prefecture_id' => $id]);
                        }
                    }
                });
        }
        // Coupe sans préfecture lisible mais rattachée à une direction : la préfecture de cette direction
        foreach (Prefecture::whereNotNull('direction_id')->get(['id', 'direction_id']) as $p) {
            $n['coupes'] += AutorisationCoupe::whereNull('prefecture_id')->where('direction_id', $p->direction_id)->update(['prefecture_id' => $p->id]);
        }
        \App\Support\CacheDrive::oublier(); // rapport par préfecture recalculé

        return $n;
    }
}
