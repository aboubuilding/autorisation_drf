<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FichierSurveille extends Model
{
    protected $table = 'fichiers_surveilles';

    protected $guarded = ['id'];

    protected $casts = ['vu_le' => 'datetime', 'modifie_le' => 'datetime'];

    public const RESULTATS = ['ajoute' => 'Ajouté à la reprise', 'deja_present' => 'Déjà dans l’application', 'illisible' => 'Illisible'];

    public function element()
    {
        return $this->belongsTo(ElementImport::class, 'element_id');
    }

    public function lot()
    {
        return $this->belongsTo(LotImport::class, 'lot_id');
    }
}
