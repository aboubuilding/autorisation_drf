<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StructureDocument extends Model
{
    protected $table = 'structures_document';

    protected $guarded = ['id'];

    public function structure()
    {
        return $this->belongsTo(StructureSuivi::class, 'structure_id');
    }
}
