<?php

namespace App\Enums;

enum StatutSource: string
{
    use Libelle;

    case Ouverte = 'ouverte';
    case Soldee = 'soldee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Ouverte => 'Ouverte',
            self::Soldee => 'Soldée',
            self::Annulee => 'Annulée',
        };
    }
}
