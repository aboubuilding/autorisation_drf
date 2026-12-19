<?php

namespace Tests;

use App\Models\{AutorisationSource, Operateur, Produit, TypeAutorisation, Transport, User};
use App\Services\{DossierService, SourceService, TransportService};

/** Jeux de données fictifs des tests. */
trait Donnees
{
    protected function utilisateur(string $role, ?array $types = null): User
    {
        $u = User::create(['name' => "Test $role", 'email' => $role.uniqid().'@drf.test', 'password' => 'Test@2026x', 'actif' => true]);
        $u->assignRole($role);
        $u->types()->sync($types ?? TypeAutorisation::pluck('id')->all());

        return $u;
    }

    protected function type(string $code = 'TRANSPORT_PLANCHES_CHEVRONS'): TypeAutorisation
    {
        return TypeAutorisation::where('code', $code)->firstOrFail();
    }

    protected function produit(string $code): int
    {
        return Produit::where('code', $code)->value('id');
    }

    protected function source(array $quantites = ['PLANCHE_BB_5M' => 1000, 'CHEVRON_2_6_BR' => 500], ?User $u = null): AutorisationSource
    {
        $o = Operateur::create(['raison_sociale' => 'Établissements EXEMPLE '.uniqid()]);

        return app(SourceService::class)->enregistrer(null, [
            'type_transport_id' => $this->type()->id, 'operateur_id' => $o->id, 'nature_source' => 'importation',
            'reference' => 'REF-'.uniqid(), 'date_autorisation' => '2026-01-15', 'provenance_pays' => 'Ghana',
            'lignes' => collect($quantites)->map(fn ($q, $c) => ['produit_id' => $this->produit($c), 'quantite_autorisee' => $q])->values()->all(),
        ], $u ?? $this->utilisateur('agent_saisie'));
    }

    protected function brouillon(AutorisationSource $s, array $quantites, ?User $u = null): Transport
    {
        return app(TransportService::class)->enregistrer(null, [
            'autorisation_importation_id' => $s->id, 'quittance_numero' => 'Q-'.uniqid(), 'quittance_date' => '2026-01-20',
            'itineraire_texte' => 'Danyi, Badou, Lomé',
            'quantites' => collect($quantites)->mapWithKeys(fn ($q, $c) => [$this->produit($c) => $q])->all(),
        ], $u ?? $this->utilisateur('agent_saisie'));
    }

    protected function valider(Transport $t, ?User $directeur = null): Transport
    {
        $directeur ??= $this->utilisateur('directeur');
        $circuit = app(DossierService::class);
        $circuit->soumettre($t);
        $circuit->verifier($t->refresh());
        $circuit->valider($t->refresh(), $directeur);

        return $t->refresh();
    }
}
