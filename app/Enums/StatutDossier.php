<?php

namespace App\Enums;

enum StatutDossier: string
{
    use Libelle;

    case Brouillon = 'brouillon';
    case AVerifier = 'a_verifier';
    case Valide = 'valide';
    case Imprime = 'imprime';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::AVerifier => 'À vérifier',
            self::Valide => 'Validée',
            self::Imprime => 'Imprimée',
            self::Annule => 'Annulée',
        };
    }

    public function couleur(): string
    {
        return match ($this) {
            self::Brouillon => 'secondary', self::AVerifier => 'warning', self::Valide => 'success',
            self::Imprime => 'primary', self::Annule => 'danger',
        };
    }

    /** Statuts d'une autorisation émise (comptée pour le quota et les statistiques). */
    public static function emis(): array
    {
        return [self::Valide->value, self::Imprime->value];
    }
}
