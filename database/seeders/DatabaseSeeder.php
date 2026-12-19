<?php

namespace Database\Seeders;

use App\Models\{Essence, Parametre, Poste, Produit, Signataire, StructureSuivi, TypeAutorisation, User};
use App\Services\ReferentielService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\{Permission, Role};
use Spatie\Permission\PermissionRegistrar;

/** Jeux de données initiaux de la section « Migrations » du document. Idempotent. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->droits();
        $admin = User::firstOrCreate(['email' => 'admin@drf.test'], ['name' => 'Administrateur', 'password' => 'Admin@2026', 'actif' => true]);
        $admin->syncRoles(['administrateur']);

        $this->parametres();
        Poste::firstOrCreate(['code' => config('drf.poste_code')], ['nom' => 'Poste principal', 'batiment' => 'Bâtiment A']);
        $structures = $this->structures();
        $this->produitsEtEssences();
        $this->types($structures);

        Signataire::firstOrCreate(['nom' => 'SIGNATAIRE EXEMPLE'], ['civilite' => 'Colonel', 'grade' => null,
            'fonction' => 'Le Directeur des Ressources Forestières', 'date_debut' => now()->startOfYear()->subYears(5), 'actif' => true]);
    }

    private function droits(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $roles = collect(config('droits.roles'))->keys()->mapWithKeys(fn ($r) => [$r => Role::findOrCreate($r)]);
        foreach (array_keys(config('droits.capacites')) as $capacite) {
            Permission::findOrCreate($capacite);
        }
        foreach ($roles as $code => $role) {
            $role->syncPermissions(array_keys(array_filter(config('droits.capacites'), fn ($r) => in_array($code, $r, true))));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function parametres(): void
    {
        $defauts = [
            'direction' => ['ville' => 'Lomé', 'direction_adresse' => 'Direction des Ressources Forestières', 'direction_boite_postale' => 'BP (à compléter)',
                'direction_telephone' => '', 'direction_fax' => '', 'direction_email' => 'drf@exemple.tg'],
            'quota' => ['seuil_alerte_quota' => '10', 'seuil_alerte_mode' => 'pourcentage'],
            'validation' => ['validation_chef' => '0', 'validite_jours_defaut' => '7'],
            'depot' => ['depot_taille_max_mo' => '15'],
            'archive' => ['archive_dossier_classement' => '0', 'archive_docx' => '0'],
            'reprise' => ['reprise_seuil_auto' => '101'],
        ];
        foreach ($defauts as $groupe => $valeurs) {
            foreach ($valeurs as $cle => $valeur) {
                Parametre::firstOrCreate(['cle' => $cle], ['valeur' => $valeur, 'groupe' => $groupe]);
            }
        }
    }

    private function structures(): array
    {
        $liste = [
            'plateaux_ouest' => ['direction_regionale', 'DR-PO', 'Direction régionale des Plateaux-Ouest', 'Plateaux-Ouest', null],
            'plateaux_est' => ['direction_regionale', 'DR-PE', 'Direction régionale des Plateaux-Est', 'Plateaux-Est', null],
            'maritime' => ['direction_regionale', 'DR-M', 'Direction régionale de la Maritime', 'Maritime', null],
            'wawa' => ['direction_prefectorale', 'DP-WA', 'Direction préfectorale de Wawa', 'Plateaux-Ouest', 'Wawa'],
            'kpele' => ['direction_prefectorale', 'DP-KP', 'Direction préfectorale de Kpélé', 'Plateaux-Ouest', 'Kpélé'],
            'ave' => ['direction_prefectorale', 'DP-AV', 'Direction préfectorale de l’Avé', 'Maritime', 'Avé'],
            'haho' => ['direction_prefectorale', 'DP-HA', 'Direction préfectorale de Haho', 'Plateaux-Est', 'Haho'],
            'odef_po' => ['secteur_odef', 'ODEF-PO', 'Secteur ODEF des Plateaux-Ouest', 'Plateaux-Ouest', null],
            'odef_asrama' => ['secteur_odef', 'ODEF-AS', 'Secteur ODEF d’Asrama', 'Plateaux-Est', 'Haho'],
        ];

        return collect($liste)->map(fn ($s) => StructureSuivi::firstOrCreate(['intitule' => $s[2]],
            ['nature' => $s[0], 'code_court' => $s[1], 'region' => $s[3], 'prefecture' => $s[4]]))->all();
    }

    private function produitsEtEssences(): void
    {
        // [code, désignation longue, libellé court, essence, unité, rang phrase, rang détail]
        $produits = [
            ['PLANCHE_BB_5M', 'planches (bois blanc)', 'planches BB 5m', 'Bois blanc', 'pièce', 1, 1],
            ['PLANCHE_MBB_2_5M', 'planches (MBB)', 'planches MBB 2,5m', 'MBB', 'pièce', 2, 2],
            ['CHEVRON_2_6_BR', 'chevrons two by six (bois rouge)', 'chevrons 2/6 BR', 'Bois rouge', 'pièce', 3, 4],
            ['CHEVRON_2_8_BR', 'chevrons two by eight (bois rouge)', 'chevrons 2/8 BR', 'Bois rouge', 'pièce', 4, 3],
            ['MORCEAU_2_6_BR_2_2M', 'morceaux chevrons two by six (bois rouge)', 'morceaux chevrons 2/6 BR 2,2m', 'Bois rouge', 'pièce', 5, 5],
            ['BILLE_TECK_SUP_50', 'billes de teck de plus de 50 cm', 'billes de plus de 50 cm', 'Teck', 'bille', 6, 6],
            ['BILLE_TECK_INF_50', 'billes de teck de moins de 50 cm', 'billes de moins de 50 cm', 'Teck', 'bille', 7, 7],
        ];
        foreach ($produits as $p) {
            Produit::firstOrCreate(['code' => $p[0]], ['designation_longue' => $p[1], 'libelle_court' => $p[2], 'essence' => $p[3],
                'unite' => $p[4], 'ordre_phrase' => $p[5], 'ordre_detail' => $p[6]]);
        }
        foreach ([['Fromager', 'Ceiba pentadra'], ['Lingué', 'Afzelia africana'], ['Bouleau d’Afrique', 'Anogeissus leocarpus'],
            ['Iatandza', 'Albizia ferruginea'], ['Teck', 'Tectona grandis']] as [$commun, $scientifique]) {
            Essence::firstOrCreate(['nom_scientifique' => $scientifique], ['nom_commun' => $commun]);
        }
    }

    private function types(array $s): void
    {
        $ref = app(ReferentielService::class);
        $produits = Produit::pluck('id', 'code');
        $types = [
            ['code' => 'TRANSPORT_PLANCHES_CHEVRONS', 'libelle' => 'Transport de planches et chevrons', 'famille' => 'transport',
                'titre' => 'Autorisation de transport de planches et chevrons', 'suffixe_numero' => 'BN/DRF/DADRF', 'classement' => 'BN',
                'gabarit' => 'transport_planches', 'unite_globale' => 'produits', 'structure_defaut' => $s['wawa']->id, 'validite_jours' => 7, 'suivi_quota' => true,
                'produits' => $produits->only(['PLANCHE_BB_5M', 'PLANCHE_MBB_2_5M', 'CHEVRON_2_6_BR', 'CHEVRON_2_8_BR', 'MORCEAU_2_6_BR_2_2M'])->values()->all()],
            ['code' => 'TRANSPORT_BILLES_TECK', 'libelle' => 'Transport de billes de teck', 'famille' => 'transport',
                'titre' => 'Autorisation de transport de billes de teck', 'suffixe_numero' => 'T/DRF/DADRF', 'classement' => 'Teck',
                'gabarit' => 'transport_teck', 'unite_globale' => 'billes', 'structure_defaut' => $s['kpele']->id, 'validite_jours' => 7, 'suivi_quota' => true,
                'references' => true, 'provenance_territoire' => true,
                'produits' => $produits->only(['BILLE_TECK_SUP_50', 'BILLE_TECK_INF_50'])->values()->all()],
            ['code' => 'RENOUVELLEMENT_DEGAGEMENT', 'libelle' => 'Renouvellement d’autorisation de dégagement', 'famille' => 'coupe',
                'titre' => 'Renouvellement d’autorisation de dégagement', 'suffixe_numero' => '/MERFPCCC/CAB/SG/DRF', 'classement' => 'BN',
                'gabarit' => 'coupe_renouvellement', 'renouvellement' => true],
            ['code' => 'COUPE_ECLAIRCIE', 'libelle' => 'Autorisation de coupe d’éclaircie sélective', 'famille' => 'coupe',
                'titre' => 'Autorisation de coupe d’éclaircie sélective', 'suffixe_numero' => '/MERFPCCC/CAB/SG/DRF', 'classement' => 'Teck',
                'gabarit' => 'coupe_eclaircie'],
        ];
        foreach ($types as $t) {
            if (TypeAutorisation::where('code', $t['code'])->exists()) {
                continue;
            }
            $type = $ref->type(null, $t + ['longueur_numero' => 4, 'remise_zero_annuelle' => true, 'niveaux_validation' => 2]);
            $copies = ['CAB', 'SG', 'IRF'];
            if ($t['code'] === 'TRANSPORT_PLANCHES_CHEVRONS') {
                $copies = array_merge($copies, ['Direction régionale des Plateaux-Ouest', 'Direction préfectorale de Wawa']);
            }
            foreach ($copies as $i => $c) {
                $type->destinataires()->create(['libelle' => $c, 'ordre' => $i + 1]);
            }
        }

        $type = TypeAutorisation::where('code', 'TRANSPORT_PLANCHES_CHEVRONS')->first();
        if (! \App\Models\Itineraire::where('type_transport_id', $type->id)->exists()) {
            $ref->itineraire(null, ['libelle' => 'Danyi – Lomé', 'type_transport_id' => $type->id, 'etapes' => array_map(fn ($l) => ['localite' => $l],
                ['Danyi', 'Djodji', 'Badou', 'Atakpamé', 'Notsé', 'Kpélé', 'Tsévié', 'Davié', 'Lomé'])]);
        }
    }
}
