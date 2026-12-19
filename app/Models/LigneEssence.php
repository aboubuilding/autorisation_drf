<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LigneEssence extends Model
{
    protected $table = 'lignes_essences';

    protected $guarded = ['id'];

    public function essence()
    {
        return $this->belongsTo(Essence::class);
    }
}
