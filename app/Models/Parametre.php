<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Parametre extends Model
{
    use Auditable;

    protected $table = 'parametres';

    protected $guarded = ['id'];

    /** Cache mémoire : tous les paramètres sont lus en une requête au premier besoin. */
    private static array $cache = [];

    private static bool $charge = false;

    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        if (! self::$charge) {
            self::$cache = static::query()->pluck('valeur', 'cle')->all() + self::$cache;
            self::$charge = true;
        }

        return self::$cache[$cle] ?? $defaut;
    }

    public static function definir(string $cle, mixed $valeur, string $groupe = 'general'): void
    {
        static::updateOrCreate(['cle' => $cle], ['valeur' => $valeur, 'groupe' => $groupe]);
        self::$cache[$cle] = $valeur;
    }

    public static function viderCache(): void
    {
        self::$cache = [];
        self::$charge = false;
    }
}
