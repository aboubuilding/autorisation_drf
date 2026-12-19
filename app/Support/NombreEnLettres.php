<?php

namespace App\Support;

/** Nombres en lettres françaises (RG12, RG24). */
class NombreEnLettres
{
    private const UNITES = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];

    private const DIZAINES = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];

    public static function entier(int $n): string
    {
        if ($n < 0) {
            return 'moins '.self::entier(-$n);
        }
        if ($n < 1000) {
            return self::centaines($n, true);
        }
        $mots = [];
        foreach ([1_000_000_000 => 'milliard', 1_000_000 => 'million'] as $valeur => $nom) {
            if ($n >= $valeur) {
                $q = intdiv($n, $valeur);
                $mots[] = self::entier($q).' '.$nom.($q > 1 ? 's' : '');
                $n %= $valeur;
            }
        }
        if ($n >= 1000) {
            $q = intdiv($n, 1000);
            // « mille » est invariable ; cent et vingt ne prennent pas de « s » devant lui
            $mots[] = $q === 1 ? 'mille' : self::centaines($q, false).' mille';
            $n %= 1000;
        }
        if ($n > 0) {
            $mots[] = self::centaines($n, true);
        }

        return implode(' ', $mots);
    }

    private static function centaines(int $n, bool $final): string
    {
        $c = intdiv($n, 100);
        $r = $n % 100;
        if ($c === 0) {
            return self::dizaines($r, $final);
        }
        $cent = $c === 1 ? 'cent' : self::UNITES[$c].' cent'.($r === 0 && $final ? 's' : '');

        return $r === 0 ? $cent : $cent.' '.self::dizaines($r, $final);
    }

    private static function dizaines(int $n, bool $final): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }
        if ($n < 70) {
            $d = self::DIZAINES[intdiv($n, 10)];
            $u = $n % 10;

            return $u === 0 ? $d : ($u === 1 ? "$d et un" : "$d-".self::UNITES[$u]);
        }
        if ($n < 80) {
            return $n === 71 ? 'soixante et onze' : 'soixante-'.self::UNITES[$n - 60];
        }
        if ($n === 80) {
            return 'quatre-vingt'.($final ? 's' : '');
        }

        return 'quatre-vingt-'.self::UNITES[$n - 80];
    }

    /** Décimal : « six virgule sept cent quarante-cinq ». */
    public static function decimal(float|string $valeur, int $precision = 3): string
    {
        [$entiere, $dec] = array_pad(explode('.', number_format((float) $valeur, $precision, '.', '')), 2, '');
        $dec = rtrim($dec, '0');
        $texte = self::entier((int) $entiere);
        if ($dec === '') {
            return $texte;
        }
        $zeros = strlen($dec) - strlen(ltrim($dec, '0'));

        return $texte.' virgule '.str_repeat('zéro ', $zeros).self::entier((int) $dec);
    }

    /** « deux cents (200) » ; les valeurs inférieures à 10 peuvent être complétées : « cinq (05) ». */
    public static function avecChiffre(int $n, int $largeur = 1): string
    {
        return self::entier($n).' ('.str_pad((string) $n, $largeur, '0', STR_PAD_LEFT).')';
    }

    public static function volume(float|string $v): string
    {
        return self::decimal($v).' ('.self::chiffre($v, 3).') m³';
    }

    public static function superficie(float|string $v): string
    {
        $chiffre = self::chiffre($v, 2);
        if (! str_contains($chiffre, ',')) {
            $chiffre = str_pad($chiffre, 2, '0', STR_PAD_LEFT);
        }

        return self::decimal($v, 2).' ('.$chiffre.') ha';
    }

    private static function chiffre(float|string $v, int $precision): string
    {
        $s = number_format((float) $v, $precision, ',', '');

        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }
}
