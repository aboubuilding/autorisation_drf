<?php

namespace App\Enums;

enum StatutElement: string
{
    use Libelle;

    case AAnalyser = 'a_analyser';
    case Analyse = 'analyse';
    case AVerifier = 'a_verifier';
    case Valide = 'valide';
    case Rejete = 'rejete';
    case Doublon = 'doublon';
    case Erreur = 'erreur';

    public function libelle(): string
    {
        return match ($this) {
            self::AAnalyser => 'À analyser',
            self::Analyse => 'Analysé',
            self::AVerifier => 'À vérifier',
            self::Valide => 'Repris',
            self::Rejete => 'Rejeté',
            self::Doublon => 'Doublon',
            self::Erreur => 'En erreur',
        };
    }
}
