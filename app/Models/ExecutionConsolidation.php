<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExecutionConsolidation extends Model
{
    protected $table = 'executions_consolidation';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['debut_le' => 'datetime', 'fin_le' => 'datetime', 'erreurs' => 'array'];
    }
}
