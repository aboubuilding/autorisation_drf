<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Quittance extends Model
{
    use AUuidEtPoste, Auditable;

    protected $table = 'quittances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_quittance' => 'date'];
    }

    public function source()
    {
        return $this->belongsTo(AutorisationSource::class, 'autorisation_importation_id');
    }

    public function transports()
    {
        return $this->hasMany(Transport::class, 'quittance_id');
    }

    public function fichiers()
    {
        return $this->morphMany(FichierArchive::class, 'objet')->orderBy('id');
    }

    /** Transport non annulé qui utilise la quittance. */
    public function transportActif()
    {
        return $this->hasOne(Transport::class)->where('statut', '!=', 'annule');
    }
}
