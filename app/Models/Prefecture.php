<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Préfecture : région, direction préfectorale liée ; les actes de coupe et de transport y sont rattachés. */
class Prefecture extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function direction()
    {
        return $this->belongsTo(StructureSuivi::class, 'direction_id');
    }

    public function coupes()
    {
        return $this->hasMany(AutorisationCoupe::class);
    }

    public function transportsDrive()
    {
        return $this->hasMany(TransportHistorique::class);
    }

    /** Transports saisis dans l'application, rattachés par leur direction préfectorale. */
    public function transports()
    {
        return $this->hasMany(Transport::class, 'prefecture_suivi_id', 'direction_id');
    }
}
