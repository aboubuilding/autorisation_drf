<?php

namespace App\Models;

use App\Enums\NatureReference;
use Illuminate\Database\Eloquent\Model;

class ReferenceDocumentaire extends Model
{
    protected $table = 'references_documentaires';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nature' => NatureReference::class, 'date_reference' => 'date'];
    }

    public function structureEmettrice()
    {
        return $this->belongsTo(StructureSuivi::class, 'structure_emettrice_id');
    }
}
