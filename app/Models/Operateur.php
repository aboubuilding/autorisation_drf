<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Operateur extends Model
{
    use AUuidEtPoste, Auditable;

    protected $table = 'operateurs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function sources()
    {
        return $this->hasMany(AutorisationSource::class, 'operateur_id');
    }

    public function transports()
    {
        return $this->hasMany(Transport::class, 'operateur_id');
    }

    public function coupes()
    {
        return $this->hasMany(AutorisationCoupe::class, 'beneficiaire_id');
    }

    public function estParticulier(): bool
    {
        return $this->type_personne === 'particulier';
    }
}
