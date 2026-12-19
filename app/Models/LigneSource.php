<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LigneSource extends Model
{
    protected $table = 'lignes_source';

    protected $guarded = ['id'];

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function source()
    {
        return $this->belongsTo(AutorisationSource::class, 'autorisation_importation_id');
    }
}
