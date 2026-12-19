<?php

namespace App\Enums;

enum StatutEntrant: string
{
    use Libelle;

    case Nouveau = 'nouveau';
    case EnTraitement = 'en_traitement';
    case Valide = 'valide';
    case Rejete = 'rejete';
    case Doublon = 'doublon';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouveau => 'Nouveau',
            self::EnTraitement => 'En traitement',
            self::Valide => 'Validé',
            self::Rejete => 'Rejeté',
            self::Doublon => 'Doublon',
        };
    }
}
