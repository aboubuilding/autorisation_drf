<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Itineraire extends Model
{
    use Auditable;

    protected $table = 'itineraires';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }

    public function etapes()
    {
        return $this->hasMany(EtapeItineraire::class, 'itineraire_id')->orderBy('ordre');
    }
}
