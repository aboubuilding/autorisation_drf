<?php

namespace App\Models;

use App\Models\Concerns\AUuidEtPoste;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\CycleDeVie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AutorisationCoupe extends Model
{
    use AUuidEtPoste, CycleDeVie, Auditable, SoftDeletes;

    protected $table = 'autorisations_coupe';

    protected $guarded = ['id'];

    public const COLONNE_TYPE = 'type_autorisation_id';

    protected function casts(): array
    {
        return ['donnees' => 'array', 'plantation_privee' => 'boolean', 'volume_m3' => 'decimal:3', 'superficie_ha' => 'decimal:2'];
    }

    /** Direction préfectorale de rattachement. */
    public function direction()
    {
        return $this->belongsTo(StructureSuivi::class, 'direction_id');
    }

    public function beneficiaire()
    {
        return $this->belongsTo(Operateur::class, 'beneficiaire_id');
    }

    public function origine()
    {
        return $this->belongsTo(AutorisationCoupe::class, 'autorisation_origine_id');
    }

    public function renouvellements()
    {
        return $this->hasMany(AutorisationCoupe::class, 'autorisation_origine_id');
    }

    /** Autorisations de coupe citées par des transports du Drive et rattachées à cet acte (quota, transports liés). */
    public function citations()
    {
        return $this->hasMany(AutorisationCitee::class, 'autorisation_coupe_id');
    }

    public function essences()
    {
        return $this->hasMany(LigneEssence::class, 'autorisation_coupe_id');
    }

    public function beneficiairePrincipal(): ?Operateur
    {
        return $this->beneficiaire;
    }

    /** Autorisation d'origine de la chaîne (RG23). */
    public function racine(): self
    {
        $a = $this;
        $vus = [];
        while ($a->origine && ! in_array($a->id, $vus, true)) {
            $vus[] = $a->id;
            $a = $a->origine;
        }

        return $a;
    }
}
