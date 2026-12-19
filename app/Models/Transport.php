<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\CycleDeVie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transport extends Model
{
    use AUuidEtPoste, CycleDeVie, Auditable, SoftDeletes;

    protected $table = 'transports';

    protected $guarded = ['id'];

    public const COLONNE_TYPE = 'type_transport_id';

    public function dossierSource()
    {
        return $this->belongsTo(AutorisationSource::class, 'autorisation_importation_id');
    }

    public function quittance()
    {
        return $this->belongsTo(Quittance::class);
    }

    public function operateur()
    {
        return $this->belongsTo(Operateur::class);
    }

    public function itineraire()
    {
        return $this->belongsTo(Itineraire::class);
    }

    public function prefectureSuivi()
    {
        return $this->belongsTo(StructureSuivi::class, 'prefecture_suivi_id');
    }

    public function lignes()
    {
        return $this->hasMany(LigneTransport::class, 'transport_id');
    }

    public function beneficiairePrincipal(): ?Operateur
    {
        return $this->operateur;
    }
}
