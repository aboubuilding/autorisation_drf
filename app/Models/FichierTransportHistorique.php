<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FichierTransportHistorique extends Model
{
    protected $table = 'fichiers_transport_historique';

    protected $guarded = ['id'];

    public const STATUTS = ['a_lire' => 'À lire', 'lu' => 'Lu', 'sans_transport' => 'Pas une autorisation de transport',
        'illisible' => 'Illisible', 'non_lu' => 'Format non lu'];

    protected function casts(): array
    {
        return ['date_creation' => 'date', 'date_modification' => 'date', 'lu_le' => 'datetime', 'classements' => 'array'];
    }

    public function actes()
    {
        return $this->hasMany(TransportHistorique::class, 'fichier_id')->orderBy('rang');
    }

    public function chemins()
    {
        return $this->hasMany(CheminTransportHistorique::class, 'fichier_id');
    }
}
