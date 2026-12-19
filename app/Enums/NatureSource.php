<?php

namespace App\Enums;

enum NatureSource: string
{
    use Libelle;

    case Importation = 'importation';
    case Prelevement = 'prelevement';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Importation => 'Autorisation d’importation',
            self::Prelevement => 'Autorisation de prélèvement',
            self::Autre => 'Autre dossier',
        };
    }
}
