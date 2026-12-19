<?php

namespace Database\Seeders;

use App\Models\{AutorisationSource, Essence, Operateur, Produit, TypeAutorisation, User};
use App\Services\{CoupeService, DossierService, SourceService, TransportService};
use Illuminate\Database\Seeder;

/** Jeu de démonstration entièrement fictif : php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Demo@2026';

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        $users = $this->comptes();
        if (AutorisationSource::exists()) {
            return;
        }
        auth()->setUser($users['directeur']);

        $op1 = Operateur::create(['raison_sociale' => 'Établissements EXEMPLE', 'civilite_directeur' => 'Monsieur', 'nom_directeur' => 'Directeur FICTIF']);
        $op2 = Operateur::create(['type_personne' => 'particulier', 'raison_sociale' => 'Particulier DÉMO', 'civilite_directeur' => 'Monsieur',
            'qualite' => 'exploitant', 'domicile' => 'Localité fictive', 'sous_couvert_de' => 'Contact FICTIF']);

        $planches = TypeAutorisation::where('code', 'TRANSPORT_PLANCHES_CHEVRONS')->first();
        $teck = TypeAutorisation::where('code', 'TRANSPORT_BILLES_TECK')->first();
        $p = Produit::pluck('id', 'code');

        $source = app(SourceService::class)->enregistrer(null, [
            'type_transport_id' => $planches->id, 'operateur_id' => $op1->id, 'nature_source' => 'importation',
            'reference' => 'DEMO-104/MERFPCCC/CAB/SG/DRF', 'date_autorisation' => now()->subDays(20)->toDateString(),
            'provenance_localite' => 'Ville frontalière', 'provenance_pays' => 'Ghana',
            'lignes' => [
                ['produit_id' => $p['PLANCHE_BB_5M'], 'quantite_autorisee' => 3400], ['produit_id' => $p['PLANCHE_MBB_2_5M'], 'quantite_autorisee' => 600],
                ['produit_id' => $p['CHEVRON_2_8_BR'], 'quantite_autorisee' => 3000], ['produit_id' => $p['CHEVRON_2_6_BR'], 'quantite_autorisee' => 6000],
                ['produit_id' => $p['MORCEAU_2_6_BR_2_2M'], 'quantite_autorisee' => 500],
            ],
        ], $users['agent_saisie']);
        app(SourceService::class)->enregistrer(null, [
            'type_transport_id' => $teck->id, 'operateur_id' => $op2->id, 'nature_source' => 'prelevement', 'reference' => 'DEMO-010/SP/MERF/SG/DRF',
            'date_autorisation' => now()->subDays(40)->toDateString(), 'provenance_localite' => 'Localité fictive', 'provenance_prefecture' => 'Kpélé',
            'provenance_region' => 'Plateaux-Ouest',
            'lignes' => [['produit_id' => $p['BILLE_TECK_SUP_50'], 'quantite_autorisee' => 5072], ['produit_id' => $p['BILLE_TECK_INF_50'], 'quantite_autorisee' => 2536]],
        ], $users['agent_saisie']);

        $transports = app(TransportService::class);
        $circuit = app(DossierService::class);
        foreach ([[200, 340, 560, 100, true], [150, 100, 200, 0, true], [50, 0, 80, 0, false]] as $i => [$pl, $c8, $c6, $m, $valider]) {
            $t = $transports->enregistrer(null, [
                'autorisation_importation_id' => $source->id, 'quittance_numero' => 'DEMO-Q'.($i + 1), 'quittance_date' => now()->subDays(5 - $i)->toDateString(),
                'itineraire_id' => \App\Models\Itineraire::value('id'), 'prefecture_suivi_id' => $planches->champ('structure_defaut'),
                'quantites' => [$p['PLANCHE_BB_5M'] => $pl, $p['CHEVRON_2_8_BR'] => $c8, $p['CHEVRON_2_6_BR'] => $c6, $p['MORCEAU_2_6_BR_2_2M'] => $m],
            ], $users['agent_saisie']);
            if ($valider) {
                $circuit->soumettre($t);
                $circuit->verifier($t->refresh());
                $circuit->valider($t->refresh(), $users['directeur']);
            }
        }

        $coupeType = TypeAutorisation::where('code', 'COUPE_ECLAIRCIE')->first();
        $coupe = app(CoupeService::class)->enregistrer(null, [
            'type_autorisation_id' => $coupeType->id, 'beneficiaire_id' => $op2->id, 'nb_pieds' => 50, 'volume_m3' => 6.745, 'superficie_ha' => 5,
            'lieu_dit' => 'Lieu fictif', 'commune' => 'Commune fictive', 'prefecture' => 'Kpélé', 'region' => 'Plateaux-Ouest',
            'essences' => [['essence_id' => Essence::where('nom_scientifique', 'Tectona grandis')->value('id'), 'nb_pieds' => 50]],
            'references' => [['nature' => 'demande', 'date_reference' => now()->subDays(30)->toDateString()],
                ['nature' => 'attestation_plantation', 'numero' => 'DEMO-AP-1', 'date_reference' => now()->subDays(25)->toDateString()]],
        ], $users['agent_saisie']);
        $circuit->soumettre($coupe);
        $circuit->verifier($coupe->refresh());
        $circuit->valider($coupe->refresh(), $users['directeur']);
    }

    /** Un compte de démonstration par profil. */
    private function comptes(): array
    {
        $types = TypeAutorisation::pluck('id')->all();

        return collect(config('droits.roles'))->keys()->mapWithKeys(function ($role) use ($types) {
            if ($role === 'administrateur') {
                return [$role => User::where('email', 'admin@drf.test')->first()];
            }
            $u = User::firstOrCreate(['email' => str_replace('_', '.', $role).'@drf.test'],
                ['name' => 'Démo '.config('droits.roles')[$role], 'password' => self::MOT_DE_PASSE, 'actif' => true]);
            $u->syncRoles([$role]);
            $u->types()->sync($role === 'agent_archives' ? [] : $types);

            return [$role => $u];
        })->all();
    }
}
