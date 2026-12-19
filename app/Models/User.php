<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use Auditable, HasRoles, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'dernier_acces_le' => 'datetime'];
    }

    public function types()
    {
        return $this->belongsToMany(TypeAutorisation::class, 'type_transport_user', 'user_id', 'type_transport_id')->withTimestamps();
    }

    public function roleCode(): ?string
    {
        return $this->roles->first()?->name;
    }

    public function roleLibelle(): string
    {
        return config('droits.roles')[$this->roleCode()] ?? '';
    }

    /**
     * Identifiants des types visibles ; null = tous les types (RG19).
     * Administrateur, directeur, et agent d'archives sans type attribué : tous.
     */
    public function idsTypesAutorises(): ?array
    {
        if ($this->hasAnyRole(['administrateur', 'directeur'])) {
            return null;
        }
        $ids = $this->types->pluck('id')->all();

        return ($ids === [] && $this->hasRole('agent_archives')) ? null : $ids;
    }

    public function peutVoirType(int $typeId): bool
    {
        $ids = $this->idsTypesAutorises();

        return $ids === null || in_array($typeId, $ids, true);
    }
}
