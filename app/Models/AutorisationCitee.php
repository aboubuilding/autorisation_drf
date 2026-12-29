<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Autorisation de coupe ou d'importation citée par des autorisations de transport du Drive. Le Drive ne contient pas
 * ces autorisations elles-mêmes (sauf certains actes de coupe) : elles sont reconstituées à partir des transports qui
 * les citent, pour suivre leur quota (quantité autorisée, transportée, restante).
 */
class AutorisationCitee extends Model
{
    protected $table = 'autorisations_citees';

    protected $guarded = ['id'];

    public const NATURES = ['coupe' => 'Autorisation de coupe', 'importation' => 'Autorisation d’importation'];

    public const QUOTAS = ['non_atteint' => 'Quota non atteint', 'atteint' => 'Quota atteint', 'depasse' => 'Quota dépassé', 'inconnu' => 'Quota non indiqué'];

    public const COULEURS = ['non_atteint' => 'success', 'atteint' => 'warning', 'depasse' => 'danger', 'inconnu' => 'secondary'];

    protected function casts(): array
    {
        return ['date_autorisation' => 'date', 'premier_transport' => 'date', 'dernier_transport' => 'date', 'quittances' => 'array'];
    }

    public function transports()
    {
        return $this->belongsToMany(TransportHistorique::class, 'transport_autorisation_citee', 'autorisation_citee_id', 'transport_historique_id');
    }

    /** Acte de coupe de l'application rattaché (même bénéficiaire, date proche), quand il est reconnu. */
    public function coupe()
    {
        return $this->belongsTo(AutorisationCoupe::class, 'autorisation_coupe_id');
    }

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }

    public function scopeDansPortee($q, User $user)
    {
        $types = $user->idsTypesAutorises();

        return $q->when($types !== null, fn ($w) => $w->where(fn ($x) => $x->whereNull('type_transport_id')->orWhereIn('type_transport_id', $types)));
    }

    public function libelleNumero(): string
    {
        return $this->numero ?: 'Sans numéro';
    }

    /** « N° 0123/MERF/SG/DRF du 12/03/2021 » */
    public function reference(): string
    {
        return trim(($this->numero ? 'N° '.$this->numero : 'Sans numéro').($this->date_autorisation ? ' du '.$this->date_autorisation->format('d/m/Y') : ''));
    }

    public function libelleQuota(): string
    {
        return self::QUOTAS[$this->statut_quota] ?? $this->statut_quota;
    }

    public function couleurQuota(): string
    {
        return self::COULEURS[$this->statut_quota] ?? 'secondary';
    }

    /** Part du quota utilisée, en pour cent (null sans quantité autorisée). */
    public function taux(): ?int
    {
        return $this->quantite_autorisee ? (int) round(100 * $this->quantite_transportee / $this->quantite_autorisee) : null;
    }
}
