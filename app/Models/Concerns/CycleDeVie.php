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
            'statut' => StatutDossier::class, 'source' => SourceDonnee::class, 'verifie' => 'boolean', 'dossier_valide' => 'boolean',
            'date_signature' => 'date', 'date_expiration' => 'date', 'valide_le' => 'datetime',
            'annule_le' => 'datetime', 'derniere_impression_le' => 'datetime',
        ]);
    }

    /** Numéro à afficher : « Brouillon » avant établissement, « Sans numéro » pour un ancien document qui n'en porte pas. */
    public function getLibelleNumeroAttribute(): string
    {
        return $this->numero_complet ?? ($this->statut === \App\Enums\StatutDossier::Brouillon ? 'Brouillon' : 'Sans numéro');
    }

    /** Invalidations et rétablissements, du plus récent au plus ancien. */
    public function invalidations()
    {
        return $this->morphMany(\App\Models\Invalidation::class, 'objet')->latest('id');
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

    /** Modifiable tant qu'il n'est pas établi (RG08). */
    public function estModifiable(): bool
    {
        return $this->statut === StatutDossier::Brouillon;
    }

    public function estExpire(): bool
    {
        return $this->estEmis() && $this->date_expiration && $this->date_expiration->lt(today());
    }

    public function scopeEmis(Builder $q): Builder
    {
        return $q->whereIn($this->getTable().'.statut', StatutDossier::emis());
    }

    /** Dossiers déclarés validés : les seuls comptés dans les statistiques. */
    public function scopeValides(Builder $q): Builder
    {
        return $this->scopeEmis($q)->where($this->getTable().'.dossier_valide', true);
    }

    /** Dossiers qui consomment le quota : établis, sauf ceux déclarés non validés. */
    public function scopeEngagentQuota(Builder $q): Builder
    {
        return $this->scopeEmis($q)->where(fn ($w) => $w->whereNull($this->getTable().'.dossier_valide')
            ->orWhere($this->getTable().'.dossier_valide', true));
    }

    public function libelleDecision(): string
    {
        return match ($this->dossier_valide) {
            null => 'Décision en attente', true => 'Validé', false => 'Invalidé',
        };
    }

    /** Statut et décision, pour le registre et les exports. */
    public function libelleEtat(): string
    {
        return $this->statut->libelle().($this->estEmis() ? ' · '.$this->libelleDecision() : '');
    }

    /** Dossier repris dont le fichier archivé n'est pas un PDF. */
    public function documentOrigine(): bool
    {
        return $this->source === SourceDonnee::Importe && $this->chemin_archive && ! str_ends_with(strtolower($this->chemin_archive), '.pdf');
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
        // Un acte établi sans numéro (ancien document repris) n'est pas un brouillon
        if ($this->numero_complet) {
            return $this->numero_complet;
        }

        return ($this->statut === \App\Enums\StatutDossier::Brouillon ? 'Brouillon' : 'Sans numéro').' · fiche '.$this->id;
    }
}
