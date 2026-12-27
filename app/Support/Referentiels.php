<?php

namespace App\Support;

use App\Enums\{Famille, NatureStructure};
use App\Models;
use App\Repositories\ReferentielRepository;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Définition des écrans de référentiels (menu 7 et utilisateurs) :
 * capacité, colonnes, champs du formulaire, règles de validation.
 */
class Referentiels
{
    public const RESSOURCES = ['operateurs', 'produits', 'itineraires', 'types', 'signataires', 'destinataires', 'structures', 'prefectures', 'essences', 'utilisateurs'];

    public static function get(string $r): array
    {
        abort_unless(in_array($r, self::RESSOURCES, true), 404);

        return self::{$r}() + ['cle' => $r, 'avec' => [], 'compte' => [], 'filtres' => [], 'triables' => [], 'capacite' => 'referentiels.gerer'];
    }

    private static function repo(): ReferentielRepository
    {
        return app(ReferentielRepository::class);
    }

    private static function operateurs(): array
    {
        return [
            'titre' => 'Opérateurs', 'icone' => 'fa-people-group', 'capacite' => 'operateurs.gerer', 'modele' => Models\Operateur::class,
            'compte' => ['sources'], 'recherche' => ['raison_sociale', 'nom_directeur', 'telephone'], 'defaut' => 'raison_sociale',
            'triables' => ['nom' => 'raison_sociale', 'importations' => 'sources_count'],
            'filtres' => ['type_personne' => ['label' => 'Type', 'options' => ['etablissement' => 'Établissement', 'particulier' => 'Particulier']]],
            'colonnes' => [
                'Raison sociale / nom' => fn ($o) => $o->raison_sociale,
                'Directeur' => fn ($o) => trim($o->civilite_directeur.' '.$o->nom_directeur) ?: '—',
                'Téléphone' => fn ($o) => $o->telephone ?: '—',
                'Importations' => fn ($o) => $o->sources_count,
            ],
            'champs' => fn () => [
                ['type_personne', 'Type de personne', 'select', ['etablissement' => 'Établissement', 'particulier' => 'Particulier'], true],
                ['raison_sociale', 'Raison sociale ou nom', 'text', null, true],
                ['civilite_directeur', 'Civilité (directeur ou particulier)', 'select', ['Monsieur' => 'Monsieur', 'Madame' => 'Madame']],
                ['nom_directeur', 'Nom du directeur'],
                ['qualite', 'Qualité (ex. exploitant)'],
                ['telephone', 'Téléphone'], ['telephone_2', 'Second téléphone'], ['domicile', 'Domicile'],
                ['sous_couvert_de', 'Sous couvert de (s/c)'], ['adresse', 'Adresse'], ['email', 'E-mail', 'email'],
            ],
            'regles' => fn ($item) => [
                'type_personne' => ['required', 'in:etablissement,particulier'],
                'raison_sociale' => ['required', 'string', 'max:200'],
                'civilite_directeur' => ['nullable', 'string', 'max:20'], 'nom_directeur' => ['nullable', 'string', 'max:200'],
                'qualite' => ['nullable', 'string', 'max:60'], 'telephone' => ['nullable', 'string', 'max:40'],
                'telephone_2' => ['nullable', 'string', 'max:40'], 'domicile' => ['nullable', 'string', 'max:200'],
                'sous_couvert_de' => ['nullable', 'string', 'max:200'], 'adresse' => ['nullable', 'string', 'max:200'],
                'email' => ['nullable', 'email', 'max:150'],
            ],
        ];
    }

    private static function produits(): array
    {
        return [
            'titre' => 'Produits', 'icone' => 'fa-boxes-stacked', 'modele' => Models\Produit::class, 'avec' => ['types'],
            'recherche' => ['code', 'designation_longue', 'libelle_court'], 'defaut' => 'ordre_detail',
            'triables' => ['code' => 'code', 'phrase' => 'ordre_phrase', 'detail' => 'ordre_detail'],
            'colonnes' => [
                'Code' => fn ($p) => $p->code, 'Désignation longue' => fn ($p) => $p->designation_longue,
                'Libellé court' => fn ($p) => $p->libelle_court, 'Essence' => fn ($p) => $p->essence, 'Unité' => fn ($p) => $p->unite,
                'Rangs (phrase / détail)' => fn ($p) => "{$p->ordre_phrase} / {$p->ordre_detail}",
                'Types associés' => fn ($p) => $p->types->pluck('libelle')->implode(', ') ?: '—',
            ],
            'champs' => fn () => [
                ['code', 'Code', 'text', null, true], ['designation_longue', 'Désignation longue (phrase d’ouverture)', 'text', null, true],
                ['libelle_court', 'Libellé court (détail)', 'text', null, true], ['essence', 'Essence'], ['unite', 'Unité', 'text', null, true],
                ['ordre_phrase', 'Rang dans la phrase d’ouverture', 'number', null, true], ['ordre_detail', 'Rang dans le détail', 'number', null, true],
                ['types', 'Types de transport associés', 'multiple', self::repo()->types('transport')],
            ],
            'valeurs' => fn ($p) => ['types[]' => $p->types->pluck('id')->all()],
            'regles' => fn ($item) => [
                'code' => ['required', 'string', 'max:60', Rule::unique('produits', 'code')->ignore($item)],
                'designation_longue' => ['required', 'string', 'max:200'], 'libelle_court' => ['required', 'string', 'max:100'],
                'essence' => ['nullable', 'string', 'max:100'], 'unite' => ['required', 'string', 'max:30'],
                'ordre_phrase' => ['required', 'integer', 'min:1'], 'ordre_detail' => ['required', 'integer', 'min:1'],
                'types' => ['array'], 'types.*' => ['exists:types_autorisation,id'],
            ],
        ];
    }

    private static function itineraires(): array
    {
        return [
            'titre' => 'Itinéraires', 'icone' => 'fa-route', 'capacite' => 'operateurs.gerer', 'modele' => Models\Itineraire::class,
            'avec' => ['type', 'etapes'], 'recherche' => ['libelle', 'texte_complet'], 'defaut' => 'libelle', 'triables' => ['libelle' => 'libelle'],
            'colonnes' => [
                'Libellé' => fn ($i) => $i->libelle, 'Étapes ordonnées' => fn ($i) => $i->etapes->pluck('localite')->implode(' → '),
                'Type associé' => fn ($i) => $i->type?->libelle ?? 'Tous',
            ],
            'champs' => fn () => [
                ['libelle', 'Libellé', 'text', null, true], ['type_transport_id', 'Type associé', 'select', self::repo()->types('transport')],
                ['etapes', 'Étapes (glisser pour ordonner)', 'repeteur', [['localite', 'Localité']]],
            ],
            'valeurs' => fn ($i) => ['etapes' => $i->etapes->map->only('localite')->all()],
            'regles' => fn ($item) => [
                'libelle' => ['required', 'string', 'max:200'], 'type_transport_id' => ['nullable', 'exists:types_autorisation,id'],
                'etapes' => ['required', 'array', 'min:2'], 'etapes.*.localite' => ['nullable', 'string', 'max:100'],
            ],
        ];
    }

    private static function types(): array
    {
        return [
            'titre' => 'Types d’autorisation', 'icone' => 'fa-tags', 'modele' => Models\TypeAutorisation::class,
            'avec' => ['produits', 'compteurs', 'poste'], 'recherche' => ['code', 'libelle'], 'defaut' => 'id',
            'triables' => ['code' => 'code', 'libelle' => 'libelle'],
            'filtres' => ['famille' => ['label' => 'Famille', 'options' => Famille::options()]],
            'colonnes' => [
                'Code' => fn ($t) => $t->code, 'Libellé' => fn ($t) => $t->libelle, 'Famille' => fn ($t) => $t->famille->libelle(),
                'Série du numéro' => fn ($t) => $t->suffixe_numero.' ('.$t->longueur_numero.' chiffres'.($t->remise_zero_annuelle ? ', remise à zéro annuelle' : '').')',
                'Quota' => fn ($t) => $t->suivi_quota ? 'Oui' : 'Non',
                'Validité' => fn ($t) => $t->validite_jours ? $t->validite_jours.' j' : '—',
                'Modèle' => fn ($t) => $t->modele_document ? basename($t->modele_document) : 'Gabarit livré',
                'Poste' => fn ($t) => $t->poste?->code ?? '—',
                'Produits' => fn ($t) => $t->produits->pluck('libelle_court')->implode(', ') ?: '—',
                'Compteurs' => fn ($t) => $t->compteurs->map(fn ($c) => ($c->annee ?: 'continu').' : '.$c->dernier_numero)->implode(' · ') ?: '—',
            ],
            'champs' => fn () => [
                ['code', 'Code', 'text', null, true], ['libelle', 'Libellé', 'text', null, true],
                ['famille', 'Famille', 'select', Famille::options(), true], ['titre', 'Titre imprimé'],
                ['suffixe_numero', 'Suffixe du numéro', 'text', null, true], ['serie_numero', 'Série (compteur partagé si identique)'],
                ['longueur_numero', 'Longueur du numéro', 'number', null, true], ['validite_jours', 'Validité (jours)', 'number'],
                ['classement', 'Classement', 'select', ['BN' => 'BN', 'Teck' => 'Teck']],
                ['poste_id', 'Poste dédié', 'select', self::repo()->postes()],
                ['remise_zero_annuelle', 'Remise à zéro chaque année', 'checkbox'], ['suivi_quota', 'Suivi de quota', 'checkbox'],
                ['produits', 'Produits associés', 'multiple', self::repo()->produits()],
                ['gabarit', 'Gabarit imprimé livré', 'select', ['transport_planches' => 'Transport planches et chevrons', 'transport_teck' => 'Transport billes de teck',
                    'coupe_renouvellement' => 'Renouvellement de dégagement', 'coupe_eclaircie' => 'Coupe d’éclaircie', 'transport' => 'Transport générique', 'coupe' => 'Coupe générique']],
                ['unite_globale', 'Unité des totaux (ex. produits, billes)'],
                ['structure_defaut', 'Préfecture de suivi par défaut', 'select', self::repo()->structures('direction_prefectorale')],
                ['references', 'Références documentaires complémentaires', 'checkbox'],
                ['provenance_territoire', 'Provenance sur le territoire (localité, préfecture, région)', 'checkbox'],
                ['renouvellement', 'Type de renouvellement', 'checkbox'],
                ['article_1', 'Article 1 (coupe ; :pieds :essences :volume :superficie :lieu :beneficiaire)', 'textarea'],
                ['champs', 'Définition des champs supplémentaires', 'repeteur', [['libelle', 'Libellé'], ['type', 'Type', ['text' => 'Texte', 'number' => 'Nombre', 'date' => 'Date']], ['requis', 'Requis', 'checkbox']]],
            ],
            'valeurs' => fn ($t) => ['produits[]' => $t->produits->pluck('id')->all(), 'champs' => $t->champ('champs', []),
                'titre' => $t->champ('titre'), 'gabarit' => $t->champ('gabarit'), 'unite_globale' => $t->champ('unite_globale'),
                'structure_defaut' => $t->champ('structure_defaut'), 'references' => (bool) $t->champ('references'),
                'provenance_territoire' => (bool) $t->champ('provenance_territoire'), 'renouvellement' => (bool) $t->champ('renouvellement'),
                'article_1' => $t->champ('article_1'), 'famille' => $t->famille->value],
            'regles' => fn ($item) => [
                'code' => ['required', 'string', 'max:60', 'regex:/^[A-Z0-9_]+$/', Rule::unique('types_autorisation', 'code')->ignore($item)],
                'libelle' => ['required', 'string', 'max:200'], 'famille' => ['required', 'in:transport,coupe'],
                'suffixe_numero' => ['required', 'string', 'max:60'], 'serie_numero' => ['nullable', 'string', 'max:60'],
                'longueur_numero' => ['required', 'integer', 'min:1', 'max:8'], 'validite_jours' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'classement' => ['nullable', 'in:BN,Teck'],
                'poste_id' => ['nullable', 'exists:postes,id'], 'remise_zero_annuelle' => ['boolean'], 'suivi_quota' => ['boolean'],
                'produits' => ['array'], 'produits.*' => ['exists:produits,id'], 'titre' => ['nullable', 'string', 'max:200'],
                'gabarit' => ['nullable', 'in:transport,transport_planches,transport_teck,coupe,coupe_renouvellement,coupe_eclaircie'],
                'unite_globale' => ['nullable', 'string', 'max:30'], 'structure_defaut' => ['nullable', 'exists:structures_suivi,id'],
                'references' => ['boolean'], 'provenance_territoire' => ['boolean'], 'renouvellement' => ['boolean'],
                'article_1' => ['nullable', 'string', 'max:2000'], 'champs' => ['array'],
                'champs.*.libelle' => ['nullable', 'string', 'max:100'], 'champs.*.type' => ['nullable', 'in:text,number,date'], 'champs.*.requis' => ['nullable'],
            ],
        ];
    }

    private static function signataires(): array
    {
        return [
            'titre' => 'Signataires', 'icone' => 'fa-signature', 'modele' => Models\Signataire::class,
            'recherche' => ['nom', 'fonction'], 'defaut' => 'date_debut', 'sens' => 'desc', 'triables' => ['nom' => 'nom', 'debut' => 'date_debut'],
            'colonnes' => [
                'Nom' => fn ($s) => $s->nom_complet, 'Grade' => fn ($s) => $s->grade, 'Fonction' => fn ($s) => $s->fonction,
                'Période' => fn ($s) => 'du '.Format::date($s->date_debut).($s->date_fin ? ' au '.Format::date($s->date_fin) : ''),
                'En vigueur' => fn ($s) => Models\Signataire::enVigueur()?->id === $s->id ? 'Oui' : 'Non',
            ],
            'champs' => fn () => [
                ['civilite', 'Civilité', 'select', ['Monsieur' => 'Monsieur', 'Madame' => 'Madame', 'Colonel' => 'Colonel', 'Lt-Colonel' => 'Lt-Colonel', 'Commandant' => 'Commandant']],
                ['nom', 'Nom', 'text', null, true], ['grade', 'Grade'], ['fonction', 'Fonction', 'text', null, true],
                ['date_debut', 'Début', 'date', null, true], ['date_fin', 'Fin', 'date'],
                ['signature', 'Image de la signature (PNG)', 'file'],
            ],
            'regles' => fn ($item) => [
                'civilite' => ['nullable', 'string', 'max:20'], 'nom' => ['required', 'string', 'max:200'], 'grade' => ['nullable', 'string', 'max:100'],
                'fonction' => ['required', 'string', 'max:200'], 'date_debut' => ['required', 'date'],
                'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'], 'signature' => ['nullable', 'file', 'mimes:png', 'max:1024'],
            ],
        ];
    }

    private static function destinataires(): array
    {
        return [
            'titre' => 'Destinataires de copie', 'icone' => 'fa-copy', 'modele' => Models\DestinataireCopie::class, 'avec' => ['type'],
            'recherche' => ['libelle'], 'defaut' => 'ordre', 'triables' => ['ordre' => 'ordre', 'type' => 'type_transport_id'],
            'filtres' => ['type_transport_id' => ['label' => 'Type', 'options' => self::repo()->types()]],
            'colonnes' => ['Type' => fn ($d) => $d->type->libelle, 'Destinataire' => fn ($d) => $d->libelle, 'Ordre' => fn ($d) => $d->ordre],
            'champs' => fn () => [
                ['type_transport_id', 'Type d’autorisation', 'select', self::repo()->types(), true],
                ['libelle', 'Destinataire', 'text', null, true], ['ordre', 'Ordre', 'number', null, true],
            ],
            'regles' => fn ($item) => ['type_transport_id' => ['required', 'exists:types_autorisation,id'],
                'libelle' => ['required', 'string', 'max:200'], 'ordre' => ['required', 'integer', 'min:1']],
        ];
    }

    private static function structures(): array
    {
        return [
            'titre' => 'Structures de suivi', 'icone' => 'fa-building-shield', 'modele' => Models\StructureSuivi::class,
            'recherche' => ['intitule', 'code_court', 'region', 'prefecture'], 'defaut' => 'intitule', 'triables' => ['intitule' => 'intitule', 'nature' => 'nature'],
            'filtres' => ['nature' => ['label' => 'Nature', 'options' => NatureStructure::options()]],
            'colonnes' => [
                'Nature' => fn ($s) => $s->nature->libelle(), 'Code' => fn ($s) => $s->code_court, 'Intitulé' => fn ($s) => $s->intitule,
                'Région' => fn ($s) => $s->region, 'Préfecture' => fn ($s) => $s->prefecture,
                'Par défaut' => fn ($s) => (string) Models\Parametre::valeur('structure_defaut.'.\Illuminate\Support\Str::slug($s->prefecture ?: $s->region)) === (string) $s->id ? 'Oui' : '',
            ],
            'champs' => fn () => [
                ['nature', 'Nature', 'select', NatureStructure::options(), true], ['code_court', 'Code court'], ['intitule', 'Intitulé', 'text', null, true],
                ['region', 'Région'], ['prefecture', 'Préfecture'],
            ],
            'valeurs' => fn ($s) => ['nature' => $s->nature->value],
            'regles' => fn ($item) => ['nature' => ['required', Rule::enum(NatureStructure::class)], 'code_court' => ['nullable', 'string', 'max:30'],
                'intitule' => ['required', 'string', 'max:200'], 'region' => ['nullable', 'string', 'max:100'], 'prefecture' => ['nullable', 'string', 'max:100']],
        ];
    }

    /** Préfectures : région, direction préfectorale liée, nombre d'actes rattachés (reporting par préfecture). */
    private static function prefectures(): array
    {
        $regions = collect(config('drf.prefectures', []))->values()->merge(Models\Prefecture::whereNotNull('region')->pluck('region'))
            ->unique()->sort()->mapWithKeys(fn ($r) => [$r => $r])->all();

        return [
            'titre' => 'Préfectures', 'icone' => 'fa-map-location-dot', 'modele' => Models\Prefecture::class, 'avec' => ['direction'],
            'compte' => ['coupes', 'transports', 'transportsDrive'], 'recherche' => ['nom', 'region'], 'defaut' => 'nom',
            'triables' => ['nom' => 'nom', 'region' => 'region', 'coupes' => 'coupes_count', 'transports' => 'transports_drive_count'],
            'filtres' => ['region' => ['label' => 'Région', 'options' => $regions]],
            'colonnes' => [
                'Préfecture' => fn ($p) => $p->nom, 'Région' => fn ($p) => $p->region ?: '—',
                'Direction préfectorale' => fn ($p) => $p->direction?->intitule ?? 'Aucune',
                'Actes de coupe' => fn ($p) => \App\Support\Format::nombre($p->coupes_count),
                'Autorisations de transport' => fn ($p) => \App\Support\Format::nombre($p->transports_count + $p->transports_drive_count),
            ],
            'champs' => fn () => [
                ['nom', 'Préfecture', 'text', null, true], ['region', 'Région', 'select', $regions],
                ['direction_id', 'Direction préfectorale liée', 'select', Models\StructureSuivi::where('nature', 'direction_prefectorale')->orderBy('intitule')->pluck('intitule', 'id')->all()],
            ],
            'regles' => fn ($item) => [
                'nom' => ['required', 'string', 'max:80', Rule::unique('prefectures', 'nom')->ignore($item?->id)],
                'region' => ['nullable', 'string', 'max:60'],
                'direction_id' => ['nullable', Rule::exists('structures_suivi', 'id')->where('nature', 'direction_prefectorale')],
            ],
        ];
    }

    private static function essences(): array
    {
        return [
            'titre' => 'Essences', 'icone' => 'fa-seedling', 'modele' => Models\Essence::class,
            'recherche' => ['nom_commun', 'nom_scientifique'], 'defaut' => 'nom_scientifique', 'triables' => ['commun' => 'nom_commun', 'scientifique' => 'nom_scientifique'],
            'colonnes' => ['Nom commun' => fn ($e) => $e->nom_commun, 'Nom scientifique' => fn ($e) => $e->nom_scientifique],
            'champs' => fn () => [['nom_commun', 'Nom commun', 'text', null, true], ['nom_scientifique', 'Nom scientifique', 'text', null, true]],
            'regles' => fn ($item) => ['nom_commun' => ['required', 'string', 'max:100'], 'nom_scientifique' => ['required', 'string', 'max:150']],
        ];
    }

    private static function utilisateurs(): array
    {
        return [
            'titre' => 'Utilisateurs et rôles', 'icone' => 'fa-users-gear', 'capacite' => 'admin.gerer', 'modele' => Models\User::class,
            'avec' => ['roles', 'types'], 'recherche' => ['name', 'email'], 'defaut' => 'name', 'triables' => ['nom' => 'name', 'acces' => 'dernier_acces_le'],
            'colonnes' => [
                'Nom' => fn ($u) => $u->name, 'E-mail' => fn ($u) => $u->email, 'Rôle' => fn ($u) => $u->roleLibelle(),
                'Types attribués' => fn ($u) => $u->types->pluck('libelle')->implode(', ') ?: '—',
                'Dernier accès' => fn ($u) => Format::dateHeure($u->dernier_acces_le),
            ],
            'champs' => fn () => [
                ['name', 'Nom', 'text', null, true], ['email', 'E-mail', 'email', null, true],
                ['role', 'Rôle', 'select', config('droits.roles'), true],
                ['types', 'Types attribués', 'multiple', self::repo()->types()],
                ['password', 'Mot de passe (laisser vide pour conserver)', 'password'],
                ['actif', 'Compte actif', 'checkbox'],
            ],
            'valeurs' => fn ($u) => ['role' => $u->roleCode(), 'types[]' => $u->types->pluck('id')->all(), 'password' => ''],
            'regles' => fn ($item) => [
                'name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($item)],
                'role' => ['required', Rule::in(array_keys(config('droits.roles')))], 'types' => ['array'], 'types.*' => ['exists:types_autorisation,id'],
                'password' => [$item ? 'nullable' : 'required', Password::min(8)->letters()->numbers()], 'actif' => ['boolean'],
            ],
        ];
    }
}
