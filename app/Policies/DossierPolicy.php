<?php

namespace App\Policies;

use App\Enums\StatutDossier;
use App\Models\{AutorisationCoupe, Transport, User};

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

    /** Brouillon : abandonné par qui le saisit. Dossier établi : administrateur seul. */
    public function delete(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can($d->statut === StatutDossier::Brouillon ? 'brouillon.gerer' : 'dossier.supprimer') && $this->portee($u, $d);
    }

    /** Numéroter et figer un brouillon pour l’imprimer. */
    public function etablir(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('brouillon.gerer') && $this->portee($u, $d) && $d->statut === StatutDossier::Brouillon;
    }

    /** « Validé / non validé » : dès que le dossier est établi. Une fois « validé », seul l’administrateur revient dessus. */
    /** Choix « validé / non validé » après impression, sur une autorisation pas encore décidée. Ensuite : invalider ou rétablir. */
    public function decider(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.decider') && $this->portee($u, $d) && $d->estEmis() && $d->dossier_valide === null;
    }

    public function invalider(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('document.invalider') && $this->portee($u, $d) && $d->estEmis() && $d->dossier_valide !== false;
    }

    public function retablir(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('document.invalider') && $this->portee($u, $d) && $d->estEmis() && $d->dossier_valide === false;
    }

    public function imprimer(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.imprimer') && $this->portee($u, $d) && $d->estEmis();
    }

    /** Numéro d'un ancien document repris (jamais celui d'un acte établi par l'application). */
    public function numeroter(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.numeroter') && $this->portee($u, $d) && $d->estEmis() && $d->source->value === 'importe';
    }

    public function annuler(User $u, Transport|AutorisationCoupe $d): bool
    {
        return $u->can('dossier.annuler') && $this->portee($u, $d) && $d->estEmis();
    }
}
