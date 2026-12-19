<?php

namespace App\Models;

use App\Enums\TypeAnomalie;
use Illuminate\Database\Eloquent\Model;

class AnomalieRapprochement extends Model
{
    protected $table = 'anomalies_rapprochement';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => TypeAnomalie::class, 'detectee_le' => 'datetime', 'resolue_le' => 'datetime'];
    }

    public function transport()
    {
        return $this->belongsTo(Transport::class);
    }

    public function resoluePar()
    {
        return $this->belongsTo(User::class, 'resolue_par');
    }
}
