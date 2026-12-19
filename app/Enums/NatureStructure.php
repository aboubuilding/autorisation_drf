<?php

namespace App\Enums;

enum NatureStructure: string
{
    use Libelle;

    case DirectionRegionale = 'direction_regionale';
    case DirectionPrefectorale = 'direction_prefectorale';
    case SecteurOdef = 'secteur_odef';

    public function libelle(): string
    {
        return match ($this) {
            self::DirectionRegionale => 'Direction régionale',
            self::DirectionPrefectorale => 'Direction préfectorale',
            self::SecteurOdef => 'Secteur ODEF',
        };
    }
}
