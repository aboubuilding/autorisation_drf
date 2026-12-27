<?php

namespace App\Enums;

enum StatutDossier: string
{
    use Libelle;

    case Brouillon = 'brouillon';
    case Valide = 'valide';
    case Imprime = 'imprime';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Valide => 'Établie',
            self::Imprime => 'Imprimée',
            self::Annule => 'Annulée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Brouillon => 'secondary', self::Valide => 'success',
            self::Imprime => 'primary', self::Annule => 'danger',
        };
    }

    /** Statuts d'une autorisation établie (numérotée). Seule la décision « validé » la fait compter. */
    public static function emis(): array
    {
        return [self::Valide->value, self::Imprime->value];
    }
}
