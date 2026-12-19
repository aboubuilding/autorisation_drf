<?php

namespace App\Policies;

use App\Models\{AutorisationSource, User};

class SourcePolicy
{
    public function viewAny(User $u): bool
    {
        return $u->can('consulter');
    }

    public function view(User $u, AutorisationSource $s): bool
    {
        return $u->can('consulter') && $u->peutVoirType($s->type_transport_id);
    }

    public function create(User $u): bool
    {
        return $u->can('sources.gerer');
    }

    public function update(User $u, AutorisationSource $s): bool
    {
        return $u->can('sources.gerer') && $u->peutVoirType($s->type_transport_id);
    }
}
