<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class LotImport extends Model
{
    use AUuidEtPoste, Auditable;

    protected $table = 'lots_import';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dossier_valide' => 'boolean', 'debut_le' => 'datetime', 'fin_le' => 'datetime'];
    }

    public function lanceur()
    {
        return $this->belongsTo(User::class, 'lance_par');
    }

    public function elements()
    {
        // chaperone : chaque élément chargé connaît déjà son lot (pas de requête par élément)
        return $this->hasMany(ElementImport::class, 'lot_id')->chaperone();
    }
}
