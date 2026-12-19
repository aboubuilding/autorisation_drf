<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Produit extends Model
{
    use Auditable;

    protected $table = 'produits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function types()
    {
        return $this->belongsToMany(TypeAutorisation::class, 'produit_type_transport', 'produit_id', 'type_transport_id')->withTimestamps();
    }
}
