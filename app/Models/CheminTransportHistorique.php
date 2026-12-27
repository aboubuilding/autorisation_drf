<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chaque exemplaire d'un fichier du dossier « DRF TRANSPORT » (les copies pointent vers le même fichier lu). */
class CheminTransportHistorique extends Model
{
    protected $table = 'chemins_transport_historique';

    protected $guarded = ['id'];

    public function fichier()
    {
        return $this->belongsTo(FichierTransportHistorique::class, 'fichier_id');
    }
}
