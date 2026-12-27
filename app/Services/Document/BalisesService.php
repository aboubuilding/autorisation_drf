<?php

namespace App\Services\Document;

use App\Enums\{NatureReference, NatureSource, NatureStructure};
use App\Models\{AutorisationCoupe, Parametre, Signataire, Transport, TypeAutorisation};
use App\Services\QuotaService;
use App\Support\{Format, NombreEnLettres as L};
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Calcule les parties variables d'un document : seul point de rédaction du texte généré. */
class BalisesService
{
    /** Balises disponibles par famille, avec leur description. */
    public const COMMUNES = [
        'numero' => 'Numéro attribué à la validation', 'numero_complet' => 'Numéro avec suffixe', 'titre' => 'Titre du document',
        'date_signature' => 'Date de signature', 'lieu_signature' => 'Ville', 'signataire' => 'Nom du signataire',
        'signataire_fonction' => 'Fonction du signataire', 'copies' => 'Liste « Copie »', 'validite_jours' => 'Durée de validité', 'qr' => 'Code QR',
    ];

    public const TRANSPORT = [
        'phrase_quantites' => 'Phrase d’ouverture', 'import_reference' => 'Référence du dossier source', 'import_date' => 'Date du dossier source',
        'quittance_numero' => 'Numéro de quittance', 'quittance_date' => 'Date de quittance', 'provenance' => 'Provenance',
        'operateur' => 'Bénéficiaire', 'directeur' => 'Directeur', 'telephone' => 'Téléphone',
        'qte_totale' => 'Quantité totale', 'qte_deja' => 'Déjà transportée', 'qte_acquittee' => 'Acquittée', 'qte_restante' => 'Restante',
        'itineraire' => 'Itinéraire', 'vehicule' => 'Véhicule', 'prefecture_suivi' => 'Préfecture de suivi', 'secteur_odef' => 'Secteur ODEF',
    ];

    public const COUPE = [
        'vus' => 'Références « Vu »', 'article_1' => 'Article 1', 'beneficiaire' => 'Bénéficiaire', 'pieds' => 'Nombre de pieds',
        'volume' => 'Volume', 'superficie' => 'Superficie', 'lieu' => 'Lieu', 'essences' => 'Essences',
    ];

    public function __construct(private QuotaService $quota) {}

    public function pour(Transport|AutorisationCoupe $d): array
    {
        $d->loadMissing('type.destinataires', 'signataire', 'structures.structure', 'references.structureEmettrice');
        $signataire = $d->signataire ?? Signataire::enVigueur();

        $b = $this->communes($d->type, $signataire) + [];
        $b['numero'] = $d->numero_seq ? str_pad((string) $d->numero_seq, $d->type->longueur_numero, '0', STR_PAD_LEFT) : '______';
        $b['numero_complet'] = $d->numero_complet ?: '______ '.ltrim($d->type->suffixe_numero);
        $b['date_signature'] = Format::dateLongue($d->date_signature) ?: '______________';
        $b['copies'] = $d->type->destinataires->pluck('libelle')
            ->merge($d->structures->sortBy('ordre')->pluck('structure.intitule'))->unique()->values()->all();
        if ($d instanceof Transport && $d->type->champ('gabarit') === 'transport_planches') {
            $b['copies'] = $d->type->destinataires->pluck('libelle')
                ->merge($d->structures->pluck('structure')->sortBy(fn ($s) => $s->nature === NatureStructure::DirectionRegionale ? 0 : 1)
                    ->map(fn ($s) => $this->abreviation($s)))->unique()->values()->all();
        }
        $b['qr'] = $d->exists && $d->estEmis() ? $this->qr($d->uuid) : '';
        $b['annule'] = $d->statut?->value === 'annule';
        $b['brouillon'] = ! $d->numero_seq;

        return $b + ($d instanceof Transport ? $this->transport($d) : $this->coupe($d));
    }

    private function abreviation($s): string
    {
        return match ($s->nature) {
            NatureStructure::DirectionRegionale => 'DRERFPCCC-'.preg_replace(['/^Direction régionale (des |de la |de l’|du |de )?/u', '/^Plateaux-/'], ['', 'P-'], $s->intitule),
            NatureStructure::DirectionPrefectorale => 'DPERFPCCC-'.$s->prefecture,
            default => $s->intitule,
        };
    }

    private function communes(TypeAutorisation $type, ?Signataire $signataire): array
    {
        return [
            'titre' => $type->champ('titre', $type->libelle),
            'suffixe' => $type->suffixe_numero,
            'validite_jours' => $type->validite_jours,
            'validite_lettres' => $type->validite_jours ? L::entier($type->validite_jours) : '',
            'lieu_signature' => Parametre::valeur('ville', 'Lomé'),
            'signataire' => $signataire?->nom_complet ?? '',
            'signataire_fonction' => $signataire?->fonction ?? '',
            'signature_image' => $signataire?->image_signature,
        ];
    }

    private function transport(Transport $t): array
    {
        $t->loadMissing('dossierSource', 'quittance', 'operateur', 'prefectureSuivi', 'lignes.produit');
        $s = $t->dossierSource;
        $o = $t->operateur;
        $q = $t->quittance;
        $unite = $t->type->champ('unite_globale', 'produits');

        $lignes = $t->lignes->where('quantite', '>', 0)->sortBy('produit.ordre_phrase');
        $objets = Format::enumeration($lignes->map(fn ($l) => L::avecChiffre($l->quantite).' '.$l->produit->designation_longue)->values()->all());

        $nature = match ($s?->nature_source) {
            NatureSource::Prelevement => 'l’autorisation de prélèvement',
            NatureSource::Autre => 'le dossier',
            default => 'l’autorisation d’importation',
        };
        $refs = $t->references->map(fn ($r) => $this->referenceEnTexte($r))->all();
        $phrase = "Une autorisation de transport de {$objets}, issus de l’exécution de {$nature} N°{$s?->reference} du "
            .Format::dateLongue($s?->date_autorisation)
            .($refs ? ', '.implode(', ', $refs) : '')
            .($q ? " et la quittance N°{$q->numero} du ".Format::dateLongue($q->date_quittance) : '')
            .', est accordée '.$this->beneficiaireEnTexte($o).', dans les conditions suivantes :';

        // Planches et chevrons : rédaction du document en usage à la direction
        $planches = $t->type->champ('gabarit') === 'transport_planches';
        if ($planches) {
            $pluriel = $o && preg_match('/^(les )?(e|é)tablissements|^ets\b/iu', $o->raison_sociale);
            $beneficiaire = ! $o || $o->estParticulier() ? $this->beneficiaireEnTexte($o)
                : ($pluriel ? 'aux ' : 'à ').$o->raison_sociale
                    .($o->nom_directeur ? ($pluriel ? ', représentés par leur directeur, ' : ', représenté par son directeur, ').trim($o->civilite_directeur.' '.$o->nom_directeur) : '')
                    .($o->telephone ? ', cél : '.$o->telephone : '')
                    .($o->domicile ? ', '.$o->domicile : '');
            $phrase = "Une autorisation de transport de {$objets}, issus de l’exécution de {$nature}"
                .($nature === 'l’autorisation d’importation' ? ' de planches et de chevrons' : '')
                ." N°{$s?->reference} du ".Format::dateLongue($s?->date_autorisation)
                .($refs ? ', '.implode(', ', $refs) : '')
                .($q ? " et la quittance N°{$q->numero} du ".Format::dateLongue($q->date_quittance).', relative au règlement de redevance sur le transport de produits forestiers' : '')
                .($s?->provenance ? " en provenance de {$s->provenance}," : ',')
                ." est accordée {$beneficiaire} dans les conditions suivantes :";
        }

        $cumuls = $this->quota->cumuls($t)->sortBy('produit.ordre_detail');
        $detail = function (string $cle) use ($cumuls) {
            return Format::enumeration($cumuls->where($cle, '>', 0)
                ->map(fn ($c) => $c[$cle].' '.$c['produit']->libelle_court)->values()->all());
        };
        $ligneQte = function (string $cle, bool $avecDetail = true) use ($cumuls, $detail, $unite) {
            $somme = (int) $cumuls->sum($cle);
            $texte = $somme === 0 ? '00' : "$somme $unite";

            return $texte.($avecDetail && $somme > 0 ? ' ('.$detail($cle).')' : '');
        };

        $parNature = fn (NatureStructure $n) => $t->structures->pluck('structure')->first(fn ($x) => $x->nature === $n);

        return [
            'phrase_quantites' => $phrase,
            'import_reference' => $s?->reference ?? '', 'import_date' => Format::dateLongue($s?->date_autorisation),
            'quittance_numero' => $q?->numero ?? '', 'quittance_date' => Format::dateLongue($q?->date_quittance),
            'provenance' => $s?->provenance ?? '',
            'operateur' => $o?->raison_sociale ?? '',
            'directeur' => trim($o?->civilite_directeur.' '.$o?->nom_directeur),
            'telephone' => collect([$o?->telephone, $o?->telephone_2])->filter()->implode(' / '),
            'sous_couvert' => $o?->sous_couvert_de ?? '',
            'qte_totale' => $ligneQte('total'),
            'qte_deja' => $ligneQte('deja', false),
            'qte_acquittee' => $ligneQte('quantite'),
            'qte_restante' => $ligneQte('restant'),
            'itineraire' => $t->itineraire_texte ?? '',
            'vehicule' => $t->vehicule ?? '',
            'prefecture_suivi' => $t->prefectureSuivi?->prefecture ?: ($t->prefectureSuivi?->intitule ?? ''),
            'directeur_suivi' => $t->prefectureSuivi?->intitule ?? '',
            'secteur_odef' => $parNature(NatureStructure::SecteurOdef)?->intitule ?? '',
            'detail_quantites' => '',
        ];
    }

    private function coupe(AutorisationCoupe $a): array
    {
        $a->loadMissing('beneficiaire', 'essences.essence', 'origine');
        $o = $a->beneficiaire;
        $renouvellement = (bool) $a->type->champ('renouvellement');

        $vus = [];
        foreach ($a->references->where('nature', '!=', NatureReference::Decret) as $i => $r) {
            if ($r->nature === NatureReference::Demande) {
                $objet = $renouvellement ? 'de renouvellement de l’autorisation de dégagement'
                    .($a->origine ? ' N°'.$a->origine->numero_complet.' du '.Format::dateLongue($a->origine->date_signature) : '')
                    : 'd’autorisation de coupe';
                $vus[] = "Vu la demande {$objet} en date du ".Format::dateLongue($r->date_reference)
                    .' de '.$this->beneficiaireEnTexte($o, false)
                    .($o?->qualite ? ", {$o->qualite}" : '')
                    .($o?->domicile ? ", domicilié à {$o->domicile}" : '')
                    .($o?->telephone ? ', Tél. : '.collect([$o->telephone, $o->telephone_2])->filter()->implode(' / ') : '').' ;';
            } else {
                $vus[] = 'Vu '.$this->referenceEnTexte($r).' ;';
            }
        }
        // Le décret, texte fixe, suit la demande
        array_splice($vus, min(1, count($vus)), 0, ['Vu le '.config('drf.decret_coupe').' ;']);

        $essences = Format::enumeration($a->essences->map(fn ($l) => $l->essence->nom_commun.' ('.$l->essence->nom_scientifique.')')->all());
        $lieu = collect([
            $a->donnees['localite'] ?? null,
            $a->lieu_dit ? 'au lieu-dit '.$a->lieu_dit : null,
            $a->commune ? 'commune de '.$a->commune : null,
            $a->prefecture ? 'préfecture de '.$a->prefecture : null,
            $a->region ? 'région '.$a->region : null,
        ])->filter()->implode(', ');
        $pieds = $a->nb_pieds ? L::avecChiffre($a->nb_pieds, 2) : '';
        $volume = $a->volume_m3 ? L::volume($a->volume_m3) : '';
        $superficie = $a->superficie_ha ? L::superficie($a->superficie_ha) : '';

        $article = $a->type->champ('article_1') ?: ($renouvellement
            ? 'Est renouvelée l’autorisation de dégagement de :pieds pieds d’arbres des essences :essences'
            : 'Est accordée une autorisation de coupe d’éclaircie sélective de :pieds pieds de :essences')
            .', d’un volume total de :volume, sur une superficie de :superficie, à :lieu, au profit de :beneficiaire.';

        return [
            'vus' => $vus,
            'article_1' => strtr($article, [':pieds' => $pieds, ':essences' => $essences, ':volume' => $volume,
                ':superficie' => $superficie, ':lieu' => $lieu, ':beneficiaire' => $this->beneficiaireEnTexte($o, false)]),
            'beneficiaire' => $o?->raison_sociale ?? '', 'pieds' => $pieds, 'volume' => $volume,
            'superficie' => $superficie, 'lieu' => $lieu, 'essences' => $essences,
        ];
    }

    private function beneficiaireEnTexte($o, bool $avecDatif = true): string
    {
        if (! $o) {
            return '';
        }
        if ($o->estParticulier()) {
            $nom = trim(($o->civilite_directeur ?: 'Monsieur/Madame').' '.$o->raison_sociale);
            $texte = ($avecDatif ? 'à ' : '').$nom;
            if ($avecDatif && $o->sous_couvert_de) {
                $texte .= ', s/c '.$o->sous_couvert_de;
            }
            if ($avecDatif && $o->telephone) {
                $texte .= ', Tél. : '.$o->telephone;
            }

            return $texte;
        }
        $pluriel = preg_match('/^(les )?(e|é)tablissements|^ets\b/iu', $o->raison_sociale);
        $texte = ($avecDatif ? ($pluriel ? 'aux ' : 'à ') : '').$o->raison_sociale;
        if ($avecDatif && $o->nom_directeur) {
            $texte .= ', représenté par son directeur '.trim($o->civilite_directeur.' '.$o->nom_directeur)
                .($o->telephone ? ' (Tél. : '.$o->telephone.')' : '');
        }

        return $texte;
    }

    private function referenceEnTexte($r): string
    {
        $nature = match ($r->nature) {
            NatureReference::Constat => 'le constat d’abattage',
            NatureReference::ConfirmationConstat => 'la confirmation de constat',
            NatureReference::ProcesVerbal => 'le procès-verbal de constat d’abattage',
            NatureReference::AttestationPlantation => 'l’attestation de plantation privée',
            NatureReference::FicheEtude => 'la fiche d’étude sylvicole',
            NatureReference::AutorisationOrigine => 'l’autorisation d’origine',
            NatureReference::AutorisationPrelevement => 'l’autorisation de prélèvement',
            NatureReference::Quittance => 'la quittance',
            NatureReference::Demande => 'la demande',
            default => 'le décret',
        };

        return $nature.($r->numero ? " N°{$r->numero}" : '')
            .($r->date_reference ? ' du '.Format::dateLongue($r->date_reference) : '')
            .($r->structureEmettrice ? " établi par {$r->structureEmettrice->intitule}" : '')
            .($r->avis ? " (avis : {$r->avis})" : '');
    }

    /** Jeton de vérification dérivé de la clé de l'application. */
    public static function jeton(string $uuid): string
    {
        return substr(hash_hmac('sha256', $uuid, config('app.key')), 0, 24);
    }

    public function qr(string $uuid): string
    {
        $url = route('verification', ['uuid' => $uuid, 'jeton' => self::jeton($uuid)]);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(180, 0), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Données d'essai fictives pour l'aperçu d'un modèle. */
    public function essai(TypeAutorisation $type): array
    {
        $type->loadMissing('destinataires');
        $b = $this->communes($type, Signataire::enVigueur()) + [
            'numero' => str_pad('1', $type->longueur_numero, '0', STR_PAD_LEFT),
            'date_signature' => Format::dateLongue(today()), 'copies' => $type->destinataires->pluck('libelle')->all(),
            'qr' => '', 'annule' => false, 'brouillon' => false,
        ];
        $b['numero_complet'] = $b['numero'].' '.ltrim($type->suffixe_numero);
        $exemples = [
            'phrase_quantites' => 'Une autorisation de transport de deux cents (200) planches (bois blanc), issus de l’exécution de l’autorisation d’importation N°000/EXEMPLE du 16 novembre 2026, est accordée aux Établissements EXEMPLE, dans les conditions suivantes :',
            'vus' => ['Vu la demande d’autorisation en date du 01 décembre 2026 de Monsieur EXEMPLE ;', 'Vu le '.config('drf.decret_coupe').' ;'],
            'article_1' => 'Est accordée une autorisation de coupe d’éclaircie sélective de cinquante (50) pieds de teck (Tectona grandis).',
            'operateur' => 'Établissements EXEMPLE', 'beneficiaire' => 'Monsieur EXEMPLE', 'itineraire' => 'Ville A, Ville B, Lomé',
            'qte_totale' => '200 produits', 'qte_deja' => '00', 'qte_acquittee' => '200 produits', 'qte_restante' => '00',
            'prefecture_suivi' => 'Wawa', 'sous_couvert' => '', 'directeur_suivi' => '', 'secteur_odef' => '', 'vehicule' => '',
        ];
        foreach (array_keys(self::TRANSPORT + self::COUPE) as $cle) {
            $b[$cle] = $exemples[$cle] ?? 'EXEMPLE';
        }

        return $b;
    }
}
