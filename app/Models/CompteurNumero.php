<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompteurNumero extends Model
{
    protected $table = 'compteurs_numero';

    protected $guarded = ['id'];

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }
}
