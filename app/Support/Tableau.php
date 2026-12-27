<?php

namespace App\Support;

/** Un tableau tient en six colonnes au plus : le surplus est réuni dans une colonne « Détails ». */
class Tableau
{
    /** Titres ramenés à $max colonnes. */
    public static function entetes(array $titres, int $max = 6): array
    {
        return count($titres) <= $max ? array_values($titres) : [...array_slice($titres, 0, $max - 1), 'Détails'];
    }

    /** Cellules correspondantes : la dernière est un tableau [titre => valeur] quand des colonnes sont réunies. */
    public static function ligne(array $titres, array $valeurs, int $max = 6): array
    {
        $titres = array_values($titres);
        $valeurs = array_values($valeurs);
        if (count($valeurs) <= $max) {
            return $valeurs;
        }

        return [...array_slice($valeurs, 0, $max - 1), array_combine(array_slice($titres, $max - 1), array_slice($valeurs, $max - 1))];
    }
}
