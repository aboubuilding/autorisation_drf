<?php

namespace App\Policies;

use App\Enums\StatutDossier;
use App\Models\{AutorisationCoupe, Parametre, Transport, User};

/** Droits sur les transports et les autorisations de coupe : matrice des profils et portée par type. */
class DossierPolicy
{
    private function portee(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->peutVoirType((int) $d->getAttribute($d::COLONNE_TYPE));
    }

    public function viewAny(User $u): bool
    {
        return $u->can('consulter');
    }

    public function view(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('consulter') && $this->portee($u, $d);
    }

    public function create(User $u): bool
    {
        return $u->can('brouillon.gerer');
    }

    public function update(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('brouillon.gerer') && $this->portee($u, $d) && $d->estModifiable();
    }

    public function delete(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('brouillon.gerer') && $this->portee($u, $d) && $d->statut === StatutDossier::Brouillon;
    }

    public function soumettre(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('brouillon.gerer') && $this->portee($u, $d) && $d->statut === StatutDossier::Brouillon
            && $d->type->niveaux_validation === 2;
    }

    public function verifier(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.verifier') && $this->portee($u, $d) && $d->statut === StatutDossier::AVerifier;
    }

    public function valider(User $u, Transport|AutorisationCoupe $d): bool
    {
        if (! $u->can('dossier.valider') || ! $this->portee($u, $d) || ! $d->estModifiable()) {
            return false;
        }
        // Validation par le chef de division : paramétrable
        if ($u->hasRole('chef_division') && ! Parametre::valeur('validation_chef')) {
            return false;
        }

        return $d->type->niveaux_validation === 2 ? $d->statut === StatutDossier::AVerifier && $d->verifie : true;
    }

    public function imprimer(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.imprimer') && $this->portee($u, $d) && $d->estEmis();
    }

    public function annuler(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.annuler') && $this->portee($u, $d) && $d->estEmis();
    }
}
