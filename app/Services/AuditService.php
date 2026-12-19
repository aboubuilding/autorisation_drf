<?php

namespace App\Services;

use App\Models\JournalAudit;
use Illuminate\Database\Eloquent\Model;

/** Journal d'audit : qui, quand, quoi, valeurs avant et après (RG20). */
class AuditService
{
    public static function noter(string $action, ?Model $objet = null, ?array $avant = null, ?array $apres = null, ?int $userId = null): void
    {
        JournalAudit::create([
            'user_id' => $userId ?? auth()->id(),
            'poste_code' => config('drf.poste_code'),
            'action' => $action,
            'objet_type' => $objet?->getMorphClass(),
            'objet_id' => $objet?->getKey(),
            'avant' => $avant,
            'apres' => $apres,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'created_at' => now(),
        ]);
    }
}
