<?php

namespace App\Enums;

trait Libelle
{
    /** Liste valeur => libellé, pour les listes déroulantes. */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->libelle()])->all();
    }
}
