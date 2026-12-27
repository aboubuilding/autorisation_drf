<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProduitTransportHistorique extends Model
{
    protected $table = 'produits_transport_historique';

    protected $guarded = ['id'];

    public $timestamps = false;
}
