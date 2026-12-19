<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DestinataireCopie extends Model
{
    use Auditable;

    protected $table = 'destinataires_copie';

    protected $guarded = ['id'];

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }
}
