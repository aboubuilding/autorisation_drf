<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** UUID et code du poste d'origine, pour fusionner plusieurs bases sans conflit. */
trait AUuidEtPoste
{
    private static array $aPoste = [];

    public static function bootAUuidEtPoste(): void
    {
        static::creating(function ($m) {
            $m->uuid = $m->uuid ?: (string) Str::uuid();
            $table = $m->getTable();
            self::$aPoste[$table] ??= Schema::hasColumn($table, 'poste_id');
            if (self::$aPoste[$table] && ! $m->poste_id) {
                $m->poste_id = config('drf.poste_code');
            }
        });
    }
}
