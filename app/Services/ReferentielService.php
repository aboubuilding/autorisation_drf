<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, AutorisationSource, Itineraire, Operateur, Parametre, Produit, Signataire, Transport, TypeAutorisation, User};
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Support\Str;

/** Traitements propres à certains référentiels. */
class ReferentielService
{
    /** Fusionne deux opérateurs en doublon : tout est rattaché à la cible. */
    public function fusionner(Operateur $source, Operateur $cible): void
    {
        if ($source->is($cible)) {
            throw new RegleMetier('Choisissez deux opérateurs différents.');
        }
        DB::transaction(function () use ($source, $cible) {
            AutorisationSource::withTrashed()->where('operateur_id', $source->id)->update(['operateur_id' => $cible->id]);
            Transport::withTrashed()->where('operateur_id', $source->id)->update(['operateur_id' => $cible->id]);
            AutorisationCoupe::withTrashed()->where('beneficiaire_id', $source->id)->update(['beneficiaire_id' => $cible->id]);
            AuditService::noter('fusion', $cible, ['operateur_supprime' => $source->only('uuid', 'raison_sociale')], null);
            $source->delete();
        });
    }

    public function itineraire(?Itineraire $i, array $data): Itineraire
    {
        return DB::transaction(function () use ($i, $data) {
            $etapes = array_values(array_filter(array_map('trim', array_column($data['etapes'] ?? [], 'localite'))));
            $champs = ['libelle' => $data['libelle'], 'type_transport_id' => $data['type_transport_id'] ?? null,
                'texte_complet' => implode(', ', $etapes)];
            $i ? $i->update($champs) : $i = Itineraire::create($champs);
            $i->etapes()->delete();
            foreach ($etapes as $n => $localite) {
                $i->etapes()->create(['ordre' => $n + 1, 'localite' => $localite]);
            }

            return $i;
        });
    }

    public function dupliquerItineraire(Itineraire $i): Itineraire
    {
        return $this->itineraire(null, ['libelle' => $i->libelle.' (copie)', 'type_transport_id' => $i->type_transport_id,
            'etapes' => $i->etapes->map->only('localite')->all()]);
    }

    /** Réordonne l'affichage des produits (phrase d'ouverture ou détail). */
    public function reordonner(array $ids, string $colonne): void
    {
        DB::transaction(function () use ($ids, $colonne) {
            foreach (array_values($ids) as $i => $id) {
                Produit::whereKey($id)->update([$colonne => $i + 1]);
            }
        });
        AuditService::noter('reordonnancement_produits', null, null, [$colonne => $ids]);
    }

    public function type(?TypeAutorisation $t, array $data): TypeAutorisation
    {
        return DB::transaction(function () use ($t, $data) {
            $schema = $t?->schema_champs ?? [];
            foreach (['titre', 'gabarit', 'unite_globale', 'article_1', 'structure_defaut'] as $cle) {
                $schema[$cle] = $data[$cle] ?? null;
            }
            foreach (['renouvellement', 'references', 'provenance_territoire'] as $cle) {
                $schema[$cle] = ! empty($data[$cle]);
            }
            $schema['champs'] = collect($data['champs'] ?? [])->filter(fn ($c) => ! empty($c['libelle']))
                ->map(fn ($c) => ['cle' => Str::snake(Str::ascii($c['libelle'])), 'libelle' => $c['libelle'],
                    'type' => $c['type'] ?? 'text', 'requis' => ! empty($c['requis'])])->values()->all();

            $champs = collect($data)->only(['code', 'libelle', 'famille', 'suffixe_numero', 'serie_numero', 'longueur_numero',
                'validite_jours', 'niveaux_validation', 'classement', 'poste_id'])->all() + ['schema_champs' => $schema];
            $champs['remise_zero_annuelle'] = ! empty($data['remise_zero_annuelle']);
            $champs['suivi_quota'] = ($data['famille'] === 'transport') && ! empty($data['suivi_quota']);
            $champs['serie_numero'] = ($champs['serie_numero'] ?? null) ?: trim($data['suffixe_numero']);

            // Un changement de suffixe ne s'applique qu'aux prochains numéros
            $t ? $t->update($champs) : $t = TypeAutorisation::create($champs);
            $t->produits()->sync($data['produits'] ?? []);

            return $t;
        });
    }

    /** Désigne le signataire en vigueur et clôt les périodes des autres. */
    public function designer(Signataire $s): void
    {
        DB::transaction(function () use ($s) {
            $debut = $s->date_debut->isFuture() ? today() : $s->date_debut;
            Signataire::whereKeyNot($s->id)->where('actif', true)->get()->each(function ($autre) {
                $autre->update(['actif' => false, 'date_fin' => $autre->date_fin ?? today()]);
            });
            $s->update(['actif' => true, 'date_fin' => null, 'date_debut' => $debut]);
        });
    }

    public function structureParDefaut(int $structureId, string $zone): void
    {
        Parametre::definir('structure_defaut.'.Str::slug($zone), $structureId, 'structures');
    }

    public function utilisateur(?User $u, array $data): User
    {
        return DB::transaction(function () use ($u, $data) {
            $champs = collect($data)->only(['name', 'email'])->all() + ['actif' => ! empty($data['actif'])];
            if (! empty($data['password'])) {
                $champs['password'] = $data['password'];
            }
            if ($u && $u->is(auth()->user()) && (! $champs['actif'] || $data['role'] !== $u->roleCode())) {
                throw new RegleMetier('Vous ne pouvez pas désactiver votre compte ni changer votre propre rôle.');
            }
            $u ? $u->update($champs) : $u = User::create($champs);
            $avant = $u->roleCode();
            $u->syncRoles([$data['role']]);
            $u->types()->sync($data['types'] ?? []);
            if ($avant !== $data['role']) {
                AuditService::noter('attribution_role', $u, ['role' => $avant], ['role' => $data['role']]);
            }

            return $u;
        });
    }

    public function reinitialiserMotDePasse(User $u): string
    {
        $mdp = Str::password(12, symbols: false);
        $u->update(['password' => Hash::make($mdp)]);
        AuditService::noter('reinitialisation_mot_de_passe', $u);

        return $mdp;
    }
}
