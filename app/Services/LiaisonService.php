<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

/** Références documentaires (RG21) et structures de suivi ou de copie (RG22) d'un dossier. */
class LiaisonService
{
    /** Remplace les références ; l'ordre saisi est conservé. */
    public function references(Model $objet, array $references): void
    {
        $objet->references()->delete();
        $ordre = 0;
        foreach ($references as $r) {
            if (empty($r['nature']) || (empty($r['numero']) && empty($r['date_reference']))) {
                continue;
            }
            $objet->references()->create([
                'nature' => $r['nature'], 'numero' => $r['numero'] ?? null, 'date_reference' => $r['date_reference'] ?? null,
                'structure_emettrice_id' => $r['structure_emettrice_id'] ?? null, 'avis' => $r['avis'] ?? null, 'ordre' => ++$ordre,
            ]);
        }
    }

    public function structures(Model $objet, array $ids, string $role): void
    {
        $objet->structures()->where('role', $role)->delete();
        foreach (array_values(array_unique(array_filter($ids))) as $i => $id) {
            $objet->structures()->create(['structure_id' => $id, 'role' => $role, 'ordre' => $i + 1]);
        }
    }
}
