<?php

namespace App\Models;

use App\Enums\StatutEntrant;
use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DocumentEntrant extends Model
{
    use AUuidEtPoste, Auditable;

    protected $table = 'documents_entrants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['statut' => StatutEntrant::class, 'depose_le' => 'datetime', 'traite_le' => 'datetime'];
    }

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }

    public function traitePar()
    {
        return $this->belongsTo(User::class, 'traite_par');
    }

    public function objet()
    {
        return $this->morphTo();
    }
}
