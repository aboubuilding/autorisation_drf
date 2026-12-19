<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use Illuminate\Database\Eloquent\Model;

class FichierArchive extends Model
{
    use AUuidEtPoste;

    protected $table = 'fichiers_archive';

    protected $guarded = ['id'];

    public function objet()
    {
        return $this->morphTo();
    }
}
