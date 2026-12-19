<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Formats français. */
class Format
{
    private const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public static function date(mixed $d): string
    {
        return $d ? Carbon::parse($d)->format('d/m/Y') : '—';
    }

    public static function dateHeure(mixed $d): string
    {
        return $d ? Carbon::parse($d)->format('d/m/Y H:i') : '—';
    }

    /** « 16 novembre 2026 » (RG12). */
    public static function dateLongue(mixed $d): string
    {
        if (! $d) {
            return '';
        }
        $d = $d instanceof CarbonInterface ? $d : Carbon::parse($d);

        return ($d->day === 1 ? '1er' : str_pad((string) $d->day, 2, '0', STR_PAD_LEFT)).' '.self::MOIS[$d->month].' '.$d->year;
    }

    public static function mois(int $m): string
    {
        return self::MOIS[$m] ?? '';
    }

    public static function nombre(mixed $n, int $decimales = 0): string
    {
        return $n === null ? '—' : number_format((float) $n, $decimales, ',', "\u{202F}");
    }

    public static function taille(int $octets): string
    {
        return $octets < 1024 * 1024 ? self::nombre($octets / 1024, 1).' Ko' : self::nombre($octets / 1048576, 1).' Mo';
    }

    /** Énumération : virgules puis « et » avant le dernier élément. */
    public static function enumeration(array $elements): string
    {
        $elements = array_values(array_filter($elements));
        if (count($elements) < 2) {
            return $elements[0] ?? '';
        }
        $dernier = array_pop($elements);

        return implode(', ', $elements).' et '.$dernier;
    }
}
