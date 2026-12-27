<?php

namespace App\Services\TransportsHistoriques;

use App\Models\{TransportHistorique, TypeAutorisation};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;

/**
 * Type d'autorisation de transport d'un acte lu dans le Drive. Le titre de l'acte fait foi (« Autorisation de transport
 * de billes de teck ») ; un titre sans produit (« Autorisation de transport ») est classé d'après le produit le plus
 * transporté de l'acte. Un type qui n'existe pas encore est créé actif, avec le gabarit générique de transport et ses
 * produits par défaut (libellés les plus fréquents des actes du Drive) : il propose aussitôt « Nouveau document ».
 */
class TypeTransportService
{
    /** Code => [libellé, mots du titre, familles de produits (ExtracteurTransport::FAMILLES)], dans l'ordre de priorité. */
    public const TYPES = [
        'TRANSPORT_HUIT_CARRES' => ['Transport de huit carrés de teck', ['huit carre', '8 carre'], []],
        'TRANSPORT_PLANCHES_CHEVRONS' => ['Transport de planches et chevrons', ['planche', 'chevron', 'latte', 'bastaing', 'sciage'], ['planche', 'planchette', 'chevron', 'latte', 'bastaing', 'sciage']],
        'TRANSPORT_MADRIERS' => ['Transport de madriers', ['madrier'], ['madrier']],
        'TRANSPORT_BILLES_TECK' => ['Transport de billes de teck', ['bille'], ['bille']],
        'TRANSPORT_GRUMES' => ['Transport de grumes et grumelles', ['grume', 'grumelle', 'equarri', 'tronc'], ['grume', 'grumelle', 'equarri', 'tronc']],
        'TRANSPORT_PERCHES_POTEAUX' => ['Transport de perches, poteaux et pieux', ['perche', 'poteau', 'pieu', 'rondin'], ['perche', 'poteau', 'rondin']],
        'TRANSPORT_BOIS_ENERGIE' => ['Transport de bois de chauffe et de charbon', ['chauffe', 'charbon', 'fagot', 'stere'], ['chauffe', 'charbon', 'fagot', 'stere']],
        'TRANSPORT_AUTRE' => ['Autres autorisations de transport', [], []],
    ];

    /** Produits par défaut d'un type créé : [code, libellé, essence, unité], d'après les libellés les plus fréquents du Drive. */
    public const PRODUITS = [
        'TRANSPORT_GRUMES' => [['GRUME_TECK', 'grumes de teck', 'Teck', 'grume'], ['GRUMELLE_TECK', 'grumelles de teck', 'Teck', 'grumelle'], ['GRUME_EQUARRIE_TECK', 'grumes équarries de teck', 'Teck', 'grume']],
        'TRANSPORT_MADRIERS' => [['MADRIER', 'madriers', null, 'pièce']],
        'TRANSPORT_HUIT_CARRES' => [['HUIT_CARRE_TECK', 'huit carrés de teck', 'Teck', 'pièce']],
        'TRANSPORT_PERCHES_POTEAUX' => [['PERCHE_TECK', 'perches de teck', 'Teck', 'perche'], ['POTEAU_TECK', 'poteaux de teck', 'Teck', 'poteau'], ['PIEU_TECK', 'pieux de teck', 'Teck', 'pieu']],
        'TRANSPORT_BOIS_ENERGIE' => [['STERE_BOIS_FEU', 'stères de bois de feu', null, 'stère']],
    ];

    private array $ids = [];

    /** Code du type d'après le titre, puis les produits (famille => quantité). */
    public static function code(?string $titre, array $produits = []): string
    {
        $t = Str::lower(Str::ascii((string) $titre));
        $t = trim(preg_replace('/^.*?\btransport\b/', '', $t));
        // Le premier produit cité dans le titre l'emporte (« grumes et pieux de teck » : grumes)
        $premier = null;
        foreach (self::TYPES as $code => [, $mots]) {
            foreach ($mots as $mot) {
                if (($p = strpos($t, $mot)) !== false && ($premier === null || $p < $premier[1])) {
                    $premier = [$code, $p];
                }
            }
        }
        if ($premier) {
            return $premier[0];
        }
        arsort($produits);
        foreach (array_keys($produits) as $famille) {
            foreach (self::TYPES as $code => [, , $familles]) {
                if (in_array($famille, $familles, true)) {
                    return $code;
                }
            }
        }

        return 'TRANSPORT_AUTRE';
    }

    /** Identifiant du type, créé désactivé s'il n'existe pas (réglages repris du type de transport existant). */
    public function id(string $code): int
    {
        if (isset($this->ids[$code])) {
            return $this->ids[$code];
        }
        $type = TypeAutorisation::where('code', $code)->first();
        if (! $type) {
            $existants = TypeAutorisation::where('famille', 'transport')->pluck('id');
            $modele = TypeAutorisation::where('famille', 'transport')->orderBy('id')->first();
            $libelle = self::TYPES[$code][0];
            $type = TypeAutorisation::create([
                'code' => $code, 'libelle' => $libelle, 'famille' => 'transport', 'actif' => true,
                'suffixe_numero' => $modele?->suffixe_numero ?? 'T/DRF', 'serie_numero' => $modele?->serie_numero ?? 'T/DRF',
                'longueur_numero' => $modele?->longueur_numero ?? 4, 'remise_zero_annuelle' => true, 'validite_jours' => $modele?->validite_jours,
                'niveaux_validation' => $modele?->niveaux_validation ?? 2, 'suivi_quota' => false,
                'schema_champs' => ['titre' => 'Autorisation de '.Str::lcfirst($libelle), 'champs' => [], 'references' => true, 'renouvellement' => false,
                    'gabarit' => 'transport', 'unite_globale' => 'produits'],
            ]);
            self::equiper($type);

            // Les agents qui voient déjà tous les types de transport voient aussi celui-ci
            self::etendrePortee($type, $existants->all());
            Cache::forget('menu.types_avec_documents');
        }

        return $this->ids[$code] = $type->id;
    }

    /** Produits par défaut du type (« Autres » : tous les produits), pour la saisie d'un nouveau document. */
    public static function equiper(TypeAutorisation $type): void
    {
        if ($type->code === 'TRANSPORT_AUTRE') {
            $type->produits()->syncWithoutDetaching(\App\Models\Produit::pluck('id'));

            return;
        }
        $ids = [];
        foreach (self::PRODUITS[$type->code] ?? [] as [$code, $libelle, $essence, $unite]) {
            $ids[] = \App\Models\Produit::firstOrCreate(['code' => $code],
                ['libelle_court' => $libelle, 'designation_longue' => $libelle, 'essence' => $essence, 'unite' => $unite])->id;
        }
        $type->produits()->syncWithoutDetaching($ids);
    }

    /** Ajoute le type à la portée des utilisateurs dont la portée couvre déjà tous les types $existants. */
    public static function etendrePortee(TypeAutorisation $type, array $existants): void
    {
        foreach (\App\Models\User::with('types')->get() as $u) {
            $ids = $u->types->pluck('id');
            if ($ids->isNotEmpty() && ! $ids->contains($type->id) && collect($existants)->diff($ids)->isEmpty()) {
                $u->types()->attach($type->id);
            }
        }
    }

    /** Type d'un acte, d'après son titre et ses lignes de produits. */
    public function pour(TransportHistorique $acte): int
    {
        $produits = $acte->lignes()->selectRaw('famille, SUM(quantite) q')->groupBy('famille')->pluck('q', 'famille')->map(fn ($q) => (float) $q)->all();

        return $this->id(self::code($acte->titre, $produits));
    }

    /** Classe les actes qui n'ont pas encore de type. */
    public function classerTous(): int
    {
        $n = 0;
        TransportHistorique::whereNull('type_transport_id')->select(['id', 'titre'])->chunkById(2000, function ($actes) use (&$n) {
            $produits = DB::table('produits_transport_historique')->whereIn('transport_historique_id', $actes->pluck('id'))
                ->selectRaw('transport_historique_id id, famille, SUM(quantite) q')->groupBy('transport_historique_id', 'famille')->get()->groupBy('id');
            foreach ($actes->groupBy(fn ($a) => self::code($a->titre, $produits->get($a->id, collect())->pluck('q', 'famille')->map(fn ($q) => (float) $q)->all())) as $code => $lot) {
                $n += TransportHistorique::whereIn('id', $lot->pluck('id'))->update(['type_transport_id' => $this->id($code)]);
            }
        });
        Cache::forget('menu.types_avec_documents');
        \App\Support\CacheDrive::oublier();

        return $n;
    }
}
