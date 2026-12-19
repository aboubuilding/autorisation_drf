<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Tri et pagination serveur des listes. */
class Liste
{
    public static function paginer($query, Request $request, array $triables, string $defaut = 'id', string $sens = 'desc', int $parPage = 20)
    {
        $tri = $request->string('tri')->toString();
        if (isset($triables[$tri])) {
            $query->orderBy($triables[$tri], $request->string('sens')->toString() === 'desc' ? 'desc' : 'asc');
        } else {
            $query->orderBy($defaut, $sens);
        }

        return $query->paginate($parPage)->withQueryString();
    }

    /** Échappe les jokers d'une recherche LIKE. */
    public static function motif(string $q): string
    {
        return '%'.addcslashes(trim($q), '%_\\').'%';
    }
}
