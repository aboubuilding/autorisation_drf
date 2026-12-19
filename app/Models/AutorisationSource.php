<?php

namespace App\Models;

use App\Enums\NatureSource;
use App\Enums\SourceDonnee;
use App\Enums\StatutSource;
use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AutorisationSource extends Model
{
    use AUuidEtPoste, Auditable, SoftDeletes;

    protected $table = 'autorisations_source';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_autorisation' => 'date', 'statut' => StatutSource::class, 'source' => SourceDonnee::class,
            'nature_source' => NatureSource::class, 'verifie' => 'boolean',
        ];
    }

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }

    public function operateur()
    {
        return $this->belongsTo(Operateur::class);
    }

    public function lignes()
    {
        return $this->hasMany(LigneSource::class, 'autorisation_importation_id');
    }

    public function quittances()
    {
        return $this->hasMany(Quittance::class, 'autorisation_importation_id');
    }

    public function transports()
    {
        return $this->hasMany(Transport::class, 'autorisation_importation_id');
    }

    public function fichiers()
    {
        return $this->morphMany(FichierArchive::class, 'objet')->orderBy('id');
    }

    public function references()
    {
        return $this->morphMany(ReferenceDocumentaire::class, 'objet')->orderBy('ordre');
    }

    /** Provenance lisible : pays pour une importation, localité du territoire sinon. */
    public function getProvenanceAttribute(): string
    {
        return collect([$this->provenance_localite, $this->provenance_prefecture, $this->provenance_region, $this->provenance_pays])
            ->filter()->implode(', ');
    }
}
