<?php

namespace App\Enums;

enum Famille: string
{
    use Libelle;

    case Transport = 'transport';
    case Coupe = 'coupe';

    public function libelle(): string
    {
        return match ($this) {
            self::Transport => 'Transport',
            self::Coupe => 'Coupe et dégagement',
        };
    }
}
