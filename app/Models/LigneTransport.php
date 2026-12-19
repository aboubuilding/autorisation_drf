<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LigneTransport extends Model
{
    protected $table = 'lignes_transport';

    protected $guarded = ['id'];

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function transport()
    {
        return $this->belongsTo(Transport::class);
    }
}
