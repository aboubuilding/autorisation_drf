<?php

namespace App\Models;

use App\Enums\StatutElement;
use Illuminate\Database\Eloquent\Model;

class ElementImport extends Model
{
    protected $table = 'elements_import';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['statut' => StatutElement::class, 'donnees_extraites' => 'array', 'anomalies' => 'array', 'verifie_le' => 'datetime'];
    }

    public function lot()
    {
        return $this->belongsTo(LotImport::class, 'lot_id');
    }

    public function transport()
    {
        return $this->belongsTo(Transport::class);
    }
}
