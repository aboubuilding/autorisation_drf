<?php

namespace App\Models;

use App\Enums\Famille;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class TypeAutorisation extends Model
{
    use Auditable;

    protected $table = 'types_autorisation';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'famille' => Famille::class, 'schema_champs' => 'array', 'remise_zero_annuelle' => 'boolean',
            'suivi_quota' => 'boolean', 'actif' => 'boolean',
        ];
    }

    public function poste()
    {
        return $this->belongsTo(Poste::class);
    }

    public function produits()
    {
        return $this->belongsToMany(Produit::class, 'produit_type_transport', 'type_transport_id', 'produit_id')->withTimestamps();
    }

    public function destinataires()
    {
        return $this->hasMany(DestinataireCopie::class, 'type_transport_id')->orderBy('ordre');
    }

    public function compteurs()
    {
        return $this->hasMany(CompteurNumero::class, 'type_transport_id')->orderBy('annee');
    }

    /** Valeur d'une clé de la définition des champs. */
    public function champ(string $cle, mixed $defaut = null): mixed
    {
        return data_get($this->schema_champs, $cle, $defaut);
    }
}
