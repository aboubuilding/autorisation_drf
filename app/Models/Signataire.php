<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Signataire extends Model
{
    use Auditable;

    protected $table = 'signataires';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date', 'actif' => 'boolean'];
    }

    /** Signataire en vigueur à une date donnée. */
    public static function enVigueur($date = null): ?self
    {
        $date = $date ? \Illuminate\Support\Carbon::parse($date) : now();

        return static::where('actif', true)->whereDate('date_debut', '<=', $date)
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $date))
            ->orderByDesc('date_debut')->first();
    }

    public function getNomCompletAttribute(): string
    {
        return trim(preg_replace('/\s+/', ' ', $this->civilite.' '.$this->grade.' '.$this->nom));
    }
}
