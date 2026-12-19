<?php

namespace App\Models\Concerns;

use App\Enums\{SourceDonnee, StatutDossier};
use App\Models\{FichierArchive, ReferenceDocumentaire, Signataire, StructureDocument, TypeAutorisation, User};
use Illuminate\Database\Eloquent\Builder;

/** Colonnes et comportements de cycle de vie communs aux transports et aux autorisations de coupe. */
trait CycleDeVie
{
    public function initializeCycleDeVie(): void
    {
        $this->mergeCasts([
            'statut' => StatutDossier::class, 'source' => SourceDonnee::class, 'verifie' => 'boolean',
            'date_signature' => 'date', 'date_expiration' => 'date', 'valide_le' => 'datetime',
            'annule_le' => 'datetime', 'derniere_impression_le' => 'datetime',
        ]);
    }

    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, static::COLONNE_TYPE);
    }

    public function signataire()
    {
        return $this->belongsTo(Signataire::class);
    }

    public function createur()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function validateur()
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function annulateur()
    {
        return $this->belongsTo(User::class, 'annule_par');
    }

    public function fichiers()
    {
        return $this->morphMany(FichierArchive::class, 'objet');
    }

    public function references()
    {
        return $this->morphMany(ReferenceDocumentaire::class, 'objet')->orderBy('ordre');
    }

    public function structures()
    {
        return $this->morphMany(StructureDocument::class, 'objet')->orderBy('ordre');
    }

    public function estEmis(): bool
    {
        return in_array($this->statut->value, StatutDossier::emis(), true);
    }

    /** Modifiable tant qu'il n'est pas validé (RG08). */
    public function estModifiable(): bool
    {
        return in_array($this->statut, [StatutDossier::Brouillon, StatutDossier::AVerifier], true);
    }

    public function estExpire(): bool
    {
        return $this->estEmis() && $this->date_expiration && $this->date_expiration->lt(today());
    }

    public function scopeEmis(Builder $q): Builder
    {
        return $q->whereIn($this->getTable().'.statut', StatutDossier::emis());
    }

    /** Portée par type (RG19). */
    public function scopeDansPortee(Builder $q, User $user): Builder
    {
        $types = $user->idsTypesAutorises();

        return $types === null ? $q : $q->whereIn($this->getTable().'.'.static::COLONNE_TYPE, $types);
    }

    public function famille(): string
    {
        return $this->getTable() === 'transports' ? 'transport' : 'coupe';
    }

    public function libelleNumero(): string
    {
        return $this->numero_complet ?: 'Brouillon n° '.$this->id;
    }
}
