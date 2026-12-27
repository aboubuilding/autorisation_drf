<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * Chiffres calculés sur les actes de transport du Drive (plus de 60 000 lignes) : gardés en cache dix minutes au
 * plus. Ils ne changent qu'à la lecture du Drive, au dédoublonnage, au classement par type, au rattachement des
 * préfectures et à l'invalidation d'un acte : chacune de ces opérations appelle oublier(), qui change la version
 * des clés ; les anciens chiffres ne sont alors plus jamais lus.
 */
class CacheDrive
{
    private const VERSION = 'drive.version';

    private const DUREE = 600;

    private static ?int $version = null;

    /** Filtres qui changent les chiffres du Drive. */
    private const FILTRES = ['type', 'operateur', 'du', 'au', 'produit', 'source', 'region'];

    public static function retenir(string $nom, ?array $portee, array $filtres, Closure $calcul): mixed
    {
        $cle = 'drive:'.self::version().':'.$nom.':'.md5(json_encode([$portee, Arr::only($filtres, self::FILTRES)]));

        return Cache::remember($cle, self::DUREE, $calcul);
    }

    public static function oublier(): void
    {
        self::$version = self::version() + 1;
        Cache::forever(self::VERSION, self::$version);
    }

    private static function version(): int
    {
        return self::$version ??= (int) Cache::get(self::VERSION, 1);
    }
}
