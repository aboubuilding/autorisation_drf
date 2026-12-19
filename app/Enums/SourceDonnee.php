<?php

namespace App\Enums;

enum SourceDonnee: string
{
    use Libelle;

    case Application = 'application';
    case Importe = 'importe';
    case Regularise = 'regularise';

    public function libelle(): string
    {
        return match ($this) {
            self::Application => 'Application',
            self::Importe => 'Importé',
            self::Regularise => 'Régularisé',
        };
    }
}
