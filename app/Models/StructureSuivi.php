<?php

namespace App\Models;

use App\Enums\NatureStructure;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class StructureSuivi extends Model
{
    use Auditable;

    protected $table = 'structures_suivi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['nature' => NatureStructure::class, 'actif' => 'boolean'];
    }
}
