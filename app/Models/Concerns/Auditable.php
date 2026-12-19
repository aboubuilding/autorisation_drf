<?php

namespace App\Models\Concerns;

use App\Services\AuditService;

/** Journalise la création, la modification et la suppression (RG20). */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => AuditService::noter('creation', $m, null, self::sansSecrets($m->getAttributes())));
        static::updated(function ($m) {
            $apres = array_diff_key($m->getChanges(), array_flip(['updated_at', 'remember_token', 'dernier_acces_le']));
            if ($apres) {
                $avant = array_intersect_key($m->getRawOriginal(), $apres);
                AuditService::noter('modification', $m, self::sansSecrets($avant), self::sansSecrets($apres));
            }
        });
        static::deleted(fn ($m) => AuditService::noter('suppression', $m, self::sansSecrets($m->getAttributes()), null));
    }

    private static function sansSecrets(array $a): array
    {
        return array_diff_key($a, array_flip(['password', 'remember_token']));
    }
}
