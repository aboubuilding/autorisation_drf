<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Parametre extends Model
{
    use Auditable;

    protected $table = 'parametres';

    protected $guarded = ['id'];

    /** Cache mémoire. */
    private static array $cache = [];

    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        if (! array_key_exists($cle, self::$cache)) {
            self::$cache[$cle] = static::where('cle', $cle)->value('valeur');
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
    }
}
