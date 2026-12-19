<?php

namespace App\Exceptions;

use RuntimeException;

/** Règle de gestion non respectée : réponse 422 avec les messages. */
class RegleMetier extends RuntimeException
{
    public function __construct(string $message, public readonly array $erreurs = [])
    {
        parent::__construct($message);
    }

    public static function liste(array $erreurs): self
    {
        return new self($erreurs[0] ?? 'Opération refusée.', $erreurs);
    }
}
