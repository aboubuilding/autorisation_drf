<?php

namespace App\Services\Reprise;

use App\Services\DossierService;
use App\Enums\{SourceDonnee, StatutDossier, StatutElement};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, AutorisationSource, CompteurNumero, ElementImport, FichierArchive, LotImport, Operateur, Parametre, Produit, Quittance, Transport, TypeAutorisation, User};
use App\Services\{ArchiveService, AuditService, LibreOffice, NumerotationService, QuotaService};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Storage};

/** Reprise de l'historique (RG16) : non destructive, idempotente par empreinte, annulable. */
class RepriseService
{
    public const HISTORIQUE = '_HISTORIQUE_ORIGINAUX';

    public function __construct(private ArchiveService $archive, private LecteurWord $lecteur, private ExtracteurService $extracteur,
        private LibreOffice $office, private NumerotationService $numerotation, private QuotaService $quota,
        private \App\Services\LiaisonService $liaisons) {}

    /** Dossiers de l'arborescence proposables comme source. */
    public function dossiers(): array
    {
        // Parcours de toute l'arborescence du Drive (long) : gardé dix minutes
        return \Illuminate\Support\Facades\Cache::remember('reprise.dossiers', 600, function () {
            $liste = collect($this->archive->disque()->allDirectories())
                ->reject(fn ($d) => str_starts_with($d, '_') && ! str_starts_with($d, '_ANCIENS'))->sort()->values();

            return $liste->combine($liste)->all();
        });
    }

    /** @return string[] */
    private function fichiers(string $dossier): array
    {
        return array_values(array_filter($this->archive->disque()->allFiles($dossier),
            fn ($f) => ! str_starts_with(basename($f), '~') && ! str_ends_with(strtolower($f), '.tmp')));
    }

    public function compter(string $dossier): array
    {
        $ext = collect($this->fichiers($dossier))->countBy(fn ($f) => match (strtolower(pathinfo($f, PATHINFO_EXTENSION))) {
            'doc' => '.doc', 'docx', 'docm' => '.docx', default => 'autres',
        });

        return ['.doc' => $ext['.doc'] ?? 0, '.docx' => $ext['.docx'] ?? 0, 'autres' => $ext['autres'] ?? 0];
    }

    /** Étape 1 : parcours récursif, empreintes, doublons exacts, copie intacte des originaux. */
    public function inventorier(string $dossier, array $options, User $user): LotImport
    {
        $disque = $this->archive->disque();
        $fichiers = $this->fichiers($dossier);
        if (! $fichiers) {
            throw new RegleMetier('Aucun fichier dans ce dossier.');
        }
        $lot = LotImport::create(['dossier_source' => $dossier, 'lance_par' => $user->id, 'debut_le' => now(), 'statut' => 'inventaire']);
        $doublons = [];
        foreach ($fichiers as $chemin) {
            $this->ajouterElement($lot, $chemin, $disque->get($chemin), $doublons);
        }
        $lot->update(['notes' => json_encode($options + ['doublons_exacts' => $doublons], JSON_UNESCAPED_UNICODE)]);
        $this->actualiser($lot);

        return $lot;
    }

    /** Lot alimenté fichier par fichier depuis un dossier surveillé, hors de l'arborescence des archives. */
    public function ouvrirLot(string $libelle, User $user): LotImport
    {
        return LotImport::create(['dossier_source' => mb_substr($libelle, 0, 255), 'lance_par' => $user->id, 'debut_le' => now(), 'statut' => 'inventaire',
            'notes' => json_encode(['surveillance' => true, 'doublons_exacts' => []], JSON_UNESCAPED_UNICODE)]);
    }

    /** L'original est copié intact dans l'historique des originaux, comme pour un lot ordinaire. */
    public function ajouterAuLot(LotImport $lot, string $chemin, string $contenu): ?ElementImport
    {
        $doublons = [];
        $element = $this->ajouterElement($lot, $chemin, $contenu, $doublons);
        if ($doublons) {
            $notes = $this->options($lot);
            $notes['doublons_exacts'] = array_merge($notes['doublons_exacts'] ?? [], $doublons);
            $lot->update(['notes' => json_encode($notes, JSON_UNESCAPED_UNICODE)]);
        }

        return $element;
    }

    private function ajouterElement(LotImport $lot, string $chemin, string $contenu, array &$doublons): ?ElementImport
    {
        $sha = hash('sha256', $contenu);
        if ($lot->elements()->where('sha256', $sha)->exists()) {
            $doublons[] = $chemin;

            return null;
        }
        $ext = mb_substr(strtolower(pathinfo($chemin, PATHINFO_EXTENSION)), 0, 10);
        $this->archive->disque()->put(self::HISTORIQUE."/lot-{$lot->id}/$chemin", $contenu);
        $dejaRepris = ElementImport::where('sha256', $sha)->where('statut', 'valide')->exists();
        $lisible = in_array($ext, ['doc', 'docx', 'docm'], true);
        return $lot->elements()->create([
            'chemin' => $chemin, 'nom_fichier' => basename($chemin), 'extension' => $ext, 'sha256' => $sha,
            'statut' => $dejaRepris ? StatutElement::Doublon : ($lisible ? StatutElement::AAnalyser : StatutElement::Rejete),
            'message_erreur' => $dejaRepris ? 'Fichier déjà repris dans un lot précédent.' : ($lisible ? null : 'Format non lu (ni .doc ni .docx).'),
        ]);
    }

    public function options(LotImport $lot): array
    {
        return json_decode((string) $lot->notes, true) ?: [];
    }

    /** Étapes 2 à 4. $limite : échantillon pilote. */
    public function analyser(LotImport $lot, ?int $limite = null, bool $erreurs = false): void
    {
        $lot->update(['statut' => 'analyse']);
        $q = $lot->elements()->where('statut', $erreurs ? 'erreur' : 'a_analyser')->orderBy('id');
        $elements = $limite ? $q->limit($limite)->get() : $q->get();
        foreach ($elements as $e) {
            try {
                $this->analyserElement($e, $this->options($lot));
            } catch (\Throwable $x) {
                report($x);
                $e->update(['statut' => StatutElement::Erreur, 'message_erreur' => mb_substr($x->getMessage(), 0, 500)]);
            }
        }

        // Validation automatique, du plus ancien au plus récent
        $seuil = (int) Parametre::valeur('reprise_seuil_auto', 101);
        $lot->elements()->where('statut', 'analyse')->get()
            ->sortBy(fn ($e) => ($e->donnees_extraites['date_signature'] ?? '9999').sprintf('%06d', $e->donnees_extraites['numero'] ?? 0))
            ->each(function (ElementImport $e) use ($seuil, $lot) {
                if ($e->score_confiance >= $seuil && ! $e->anomalies && ! empty($e->donnees_extraites['numero'])) {
                    try {
                        $this->valider($e, $lot->lanceur, false);

                        return;
                    } catch (RegleMetier $x) {
                        $e->anomalies = [$x->getMessage()];
                    }
                }
                $e->statut = StatutElement::AVerifier;
                $e->save();
            });

        $lot->update(['statut' => $lot->elements()->where('statut', 'a_analyser')->exists() ? 'partiel' : 'termine', 'fin_le' => now()]);
        $this->actualiser($lot);
    }

    /** Analyse un document à son ouverture, sans jamais le valider : le formulaire est prérempli. */
    public function preparer(ElementImport $e): void
    {
        if (! in_array($e->statut, [StatutElement::AAnalyser, StatutElement::Erreur], true)
            || in_array($e->lot->statut, ['annule', 'cloture'], true)) {
            return;
        }
        try {
            $this->analyserElement($e, $this->options($e->lot));
            if ($e->statut === StatutElement::Analyse) {
                $e->update(['statut' => StatutElement::AVerifier]);
            }
        } catch (\Throwable $x) {
            report($x);
            $e->update(['statut' => StatutElement::Erreur, 'message_erreur' => mb_substr($x->getMessage(), 0, 500)]);
        }
        $this->actualiser($e->lot);
    }

    /**
     * Date proposée au vérificateur quand le document n'en porte pas (aucun numéro n'est proposé). La date est celle de création
     * du fichier Word ; un fichier recopié d'un ancien garde l'ancienne date, qui ne peut pas précéder les
     * références « Vu » : la date de dernière modification est alors retenue.
     */
    public function proposition(ElementImport $e, array $d): array
    {
        try {
            $dates = $this->lecteur->dates($this->docx($e));
        } catch (\Throwable) {
            $dates = ['cree' => null, 'modifie' => null];
        }
        $plancher = collect($d['references'] ?? [])->pluck('date_reference')->push($d['date_importation'] ?? null, $d['date_quittance'] ?? null)->filter()->max();
        $date = $d['date_signature'] ?? collect([$dates['cree'], $dates['modifie']])
            ->first(fn ($x) => $x && (! $plancher || $x >= $plancher) && $x <= today()->toDateString())
            ?? today()->toDateString();

        // Le numéro n'est jamais proposé pour un ancien document : seul celui lu dans le document est repris
        return $dates + ['date_signature' => $date, 'numero' => $d['numero'] ?? null];
    }

    /** Contenu .docx de travail (les .doc sont convertis par LibreOffice). */
    public function docx(ElementImport $e): string
    {
        $contenu = $this->original($e);

        return $e->extension === 'doc' ? $this->office->convertir($contenu, 'doc', 'docx') : $contenu;
    }

    public function original(ElementImport $e): string
    {
        return $this->archive->disque()->get(self::HISTORIQUE."/lot-{$e->lot_id}/{$e->chemin}");
    }

    /** Aperçu PDF si LibreOffice est disponible. */
    public function apercuPdf(ElementImport $e): ?string
    {
        if (! $this->office->disponible()) {
            return null;
        }
        $cache = "reprise/{$e->sha256}.pdf";
        if (! Storage::disk('local')->exists($cache)) {
            Storage::disk('local')->put($cache, $this->office->convertir($this->original($e), $e->extension, 'pdf'));
        }

        return Storage::disk('local')->get($cache);
    }

    public function texte(ElementImport $e): array
    {
        // Sans LibreOffice, un .doc est lu directement (texte seul)
        if ($e->extension === 'doc' && ! $this->office->disponible()) {
            return app(LecteurDoc::class)->lire($this->original($e));
        }

        return $this->lecteur->lire($this->docx($e));
    }

    private function analyserElement(ElementImport $e, array $options): void
    {
        $d = $this->extracteur->extraire($this->texte($e), $options['type_probable'] ?? null);
        $annee = $d['date_signature'] ? (int) substr($d['date_signature'], 0, 4) : null;
        if ($annee && ((! empty($options['du']) && $d['date_signature'] < $options['du']) || (! empty($options['au']) && $d['date_signature'] > $options['au']))) {
            $e->update(['statut' => StatutElement::Rejete, 'donnees_extraites' => $d, 'message_erreur' => 'Hors de la période demandée.']);

            return;
        }
        [$anomalies, $score] = $this->controler($d);
        $type = $d['type_id'] ? TypeAutorisation::find($d['type_id']) : null;
        $e->update(['statut' => StatutElement::Analyse, 'type_detecte' => $type?->code, 'donnees_extraites' => $d,
            'anomalies' => $anomalies, 'score_confiance' => $score, 'message_erreur' => null]);
    }

    /** @return array{0: string[], 1: int} anomalies et score de confiance */
    public function controler(array $d): array
    {
        $a = [];
        $score = 0;
        $type = $d['type_id'] ? TypeAutorisation::find($d['type_id']) : null;
        $coupe = $type?->famille->value === 'coupe';
        $points = ['type_id' => [20, 'Type non reconnu.'], 'numero' => [20, 'Numéro non lu.'], 'date_signature' => [15, 'Date non lue.'],
            'operateur' => [15, 'Opérateur non lu.']];
        $points += $coupe ? ['nb_pieds' => [30, 'Nombre de pieds non lu.']]
            : ['reference' => [10, 'Importation non retrouvée.'], 'quittance' => [5, 'Quittance non lue.'], 'lignes' => [15, 'Quantités non lues.']];
        if (empty($d['numero']) && empty($d['date_signature'])) {
            unset($points['numero'], $points['date_signature']);
            $score += 35;
        }
        foreach ($points as $cle => [$poids, $message]) {
            empty($d[$cle]) ? $a[] = $message : $score += $poids;
        }
        if ($d['date_signature'] && ($d['date_signature'] > today()->toDateString() || $d['date_signature'] < '2000-01-01')) {
            $a[] = 'Date peu plausible.';
            $score -= 20;
        }
        if (! $coupe && $d['total_lu'] && $d['lignes'] && array_sum($d['lignes']) !== (int) $d['total_lu']) {
            $a[] = 'La somme des produits diffère du total lu.';
            $score -= 20;
        }
        if ($type && $d['numero'] && $d['date_signature'] && $this->existant($type, $d)) {
            $a[] = 'Numéro déjà existant.';
            $score -= 30;
        }

        return [$a, max(0, min(100, $score))];
    }

    private function existant(TypeAutorisation $type, array $d): Transport|AutorisationCoupe|null
    {
        $classe = $type->famille->value === 'coupe' ? AutorisationCoupe::class : Transport::class;

        return $classe::withTrashed()->where('annee', (int) substr($d['date_signature'], 0, 4))
            ->where('numero_complet', $this->numerotation->formater($type, (int) $d['numero']))->first();
    }

    public function corriger(ElementImport $e, array $data): void
    {
        $this->exigerOuvert($e);
        $d = array_merge($e->donnees_extraites ?? ['total_lu' => null, 'autorisees' => [], 'lignes' => [], 'deja_lu' => null], $data);
        $d['lignes'] = array_filter(array_map('intval', $d['lignes'] ?? []));
        $d['autorisees'] = array_filter(array_map('intval', $d['autorisees'] ?? []));
        $d += array_fill_keys(['type_id', 'numero', 'date_signature', 'operateur', 'reference', 'quittance', 'nb_pieds', 'total_lu'], null);
        [$anomalies, $score] = $this->controler($d);
        $e->update(['donnees_extraites' => $d, 'anomalies' => $anomalies, 'score_confiance' => $score, 'statut' => StatutElement::AVerifier,
            'type_detecte' => $d['type_id'] ? TypeAutorisation::find($d['type_id'])?->code : null]);
    }

    /** Étape 6 : création des enregistrements (source « importé »), rangement et JSON. */
    public function valider(ElementImport $e, User $user, bool $verifie = true): void
    {
        $this->exigerOuvert($e);
        $d = $e->donnees_extraites ?? [];
        $type = empty($d['type_id']) ? null : TypeAutorisation::find($d['type_id']);
        $coupe = $type?->famille->value === 'coupe';
        // Sans date : document préparé mais pas encore signé, repris en brouillon. Un ancien document daté
        // mais sans numéro est repris tel quel, sans numéro : aucun numéro n'est inventé (le numéro se renseigne plus tard)
        $brouillon = empty($d['numero']) && empty($d['date_signature']);
        $sansNumero = ! $brouillon && empty($d['numero']);
        $requis = ($brouillon ? [] : ['date_signature' => 'la date'])
            + ['operateur' => $coupe ? 'le bénéficiaire' : 'l’opérateur']
            + ($coupe ? [] : ['reference' => 'l’importation', 'lignes' => 'les quantités']);
        if (! $type) {
            throw new RegleMetier('Choisissez le type.');
        }
        foreach ($requis as $cle => $libelle) {
            if (empty($d[$cle])) {
                throw new RegleMetier("Renseignez $libelle.");
            }
        }

        // Choix du document, sinon celui fait pour l’ensemble du lot
        $decision = array_key_exists('dossier_valide', $d) ? $d['dossier_valide'] : $e->lot->dossier_valide;
        $decision = $decision === null || $decision === '' ? null : (bool) $decision;

        DB::transaction(function () use ($e, $d, $type, $coupe, $user, $verifie, $brouillon, $sansNumero, $decision) {
            if (! $brouillon && ! $sansNumero && $this->existant($type, $d)) {
                throw new RegleMetier('Numéro déjà existant.');
            }
            $date = $brouillon ? null : Carbon::parse($d['date_signature']);
            $crees = [];
            $operateur = Operateur::firstOrCreate(['raison_sociale' => $d['operateur']], array_filter([
                'type_personne' => $coupe ? 'particulier' : 'etablissement', 'telephone' => $d['telephone'] ?? null,
                'domicile' => $d['domicile'] ?? null, 'sous_couvert_de' => $d['sous_couvert'] ?? null, 'qualite' => $d['qualite'] ?? null]));
            if ($operateur->wasRecentlyCreated) {
                $crees['operateur_id'] = $operateur->id;
            }
            $commun = ['source' => SourceDonnee::Importe, 'verifie' => $verifie, 'created_by' => $user->id, 'dossier_valide' => $decision] + ($brouillon
                ? ['statut' => StatutDossier::Brouillon]
                : ['annee' => $date->year, 'numero_seq' => $sansNumero ? null : (int) $d['numero'],
                    'numero_complet' => $sansNumero ? null : $this->numerotation->formater($type, (int) $d['numero']),
                    'statut' => StatutDossier::Valide, 'date_signature' => $date, 'valide_par' => $user->id, 'valide_le' => $date,
                    'date_expiration' => $type->validite_jours ? $date->copy()->addDays($type->validite_jours) : null]);

            if ($coupe) {
                $dossier = AutorisationCoupe::create($commun + ['type_autorisation_id' => $type->id, 'beneficiaire_id' => $operateur->id,
                    'direction_id' => app(\App\Services\DirectionService::class)->pour($d['prefecture'] ?? null)?->id,
                    'prefecture_id' => \App\Services\DirectionService::prefectureId($d['prefecture'] ?? null)]
                    + collect($d)->only(['nb_pieds', 'volume_m3', 'superficie_ha', 'lieu_dit', 'commune', 'prefecture', 'region'])->all()
                    + ['plantation_privee' => true, 'donnees' => array_filter(['localite' => $d['localite'] ?? null])]);
                $crees['coupe_id'] = $dossier->id;
                if (! empty($d['essence_id'])) {
                    $dossier->essences()->create(['essence_id' => $d['essence_id']]);
                }
                $this->liaisons->references($dossier, $d['references'] ?? []);
            } else {
                $source = AutorisationSource::where('reference', $d['reference'])->first();
                if (! $source) {
                    if (! $date && empty($d['date_importation'])) {
                        throw new RegleMetier('Renseignez la date de l’importation.');
                    }
                    $source = AutorisationSource::create(['type_transport_id' => $type->id, 'operateur_id' => $operateur->id, 'reference' => $d['reference'],
                        'nature_source' => 'importation', 'date_autorisation' => $d['date_importation'] ?? $date, 'source' => SourceDonnee::Importe,
                        'verifie' => $verifie, 'created_by' => $user->id]);
                    $crees['source_id'] = $source->id;
                }
                foreach (($d['autorisees'] ?? []) + $d['lignes'] as $code => $q) {
                    if ($produit = Produit::where('code', $code)->first()) {
                        $source->lignes()->firstOrCreate(['produit_id' => $produit->id], ['quantite_autorisee' => $d['autorisees'][$code] ?? $q]);
                    }
                }
                $quittanceId = null;
                if (! empty($d['quittance'])) {
                    $quittance = Quittance::firstOrCreate(['numero' => $d['quittance']],
                        ['autorisation_importation_id' => $source->id, 'date_quittance' => $d['date_quittance'] ?? $date ?? today()]);
                    $quittanceId = $quittance->id;
                    if ($quittance->wasRecentlyCreated) {
                        $crees['quittance_id'] = $quittance->id;
                    }
                }
                $dossier = Transport::create($commun + ['type_transport_id' => $type->id, 'operateur_id' => $operateur->id,
                    'autorisation_importation_id' => $source->id, 'quittance_id' => $quittanceId, 'itineraire_texte' => $d['itineraire'] ?? null]);
                foreach ($d['lignes'] as $code => $q) {
                    if ($produit = Produit::where('code', $code)->first()) {
                        $dossier->lignes()->create(['produit_id' => $produit->id, 'quantite' => $q]);
                    }
                }
                $this->quota->majStatut($source);
            }
            if ($brouillon) {
                $e->update(['statut' => StatutElement::Valide, 'transport_id' => $coupe ? null : $dossier->id,
                    'donnees_extraites' => $d + ['crees' => $crees], 'verifie_par' => $user->id, 'verifie_le' => now()]);

                return;
            }
            if (! $sansNumero) {
                $this->numerotation->positionner($type, $date->year, (int) $d['numero']);
            }

            // Copie vers <Type>/<Année>/ ; l'original reste en place
            $dossier->setRelation('type', $type);
            $contenu = $this->original($e);
            $chemin = $this->archive->cheminBase($dossier).'.'.$e->extension;
            $this->archive->disque()->put($chemin, $contenu);
            FichierArchive::updateOrCreate(['objet_type' => $dossier->getMorphClass(), 'objet_id' => $dossier->id, 'nature' => 'docx', 'chemin' => $chemin],
                ['sha256' => $e->sha256, 'taille' => strlen($contenu)]);
            $dossier->forceFill(['chemin_archive' => $chemin])->saveQuietly();
            $this->archive->ecrireJson($dossier->fresh());

            $e->update(['statut' => StatutElement::Valide, 'transport_id' => $coupe ? null : $dossier->id,
                'donnees_extraites' => $d + ['crees' => $crees], 'verifie_par' => $verifie ? $user->id : null, 'verifie_le' => $verifie ? now() : null]);
        });
        $this->actualiser($e->lot);
    }

    /**
     * « Validé / non validé » pour l’ensemble d’un lot : appliqué aux dossiers déjà repris et retenu pour
     * ceux qui restent à reprendre.
     *
     * @return array{appliques: int, refus: string[]}
     */
    public function deciderLot(LotImport $lot, bool $valide, User $user): array
    {
        if ($lot->statut === 'annule') {
            throw new RegleMetier('Ce lot est annulé.');
        }
        $lot->update(['dossier_valide' => $valide]);
        $appliques = 0;
        $refus = [];
        foreach ($lot->elements()->orderBy('id')->get() as $e) {
            $d = $e->donnees_extraites;
            if ($e->statut !== StatutElement::Valide) {
                if ($d !== null) {
                    $e->update(['donnees_extraites' => ['dossier_valide' => $valide] + $d]);
                }

                continue;
            }
            $dossier = $this->dossierCree($e);
            if (! $dossier || $dossier->statut === StatutDossier::Annule) {
                continue;
            }
            // Un document validé ou invalidé ne change plus par le choix du lot : il s'invalide ou se rétablit un par un, avec motif
            if ($dossier->dossier_valide !== null && $dossier->dossier_valide !== $valide) {
                $refus[] = ($dossier->numero_complet ?? $e->nom_fichier).' : déjà '.($dossier->dossier_valide ? 'validé, à invalider' : 'invalidé, à rétablir').' depuis sa fiche.';

                continue;
            }
            try {
                $dossier->estEmis() ? app(DossierService::class)->decider($dossier, $valide) : $dossier->update(['dossier_valide' => $valide]);
                $appliques++;
            } catch (RegleMetier $x) {
                $refus[] = ($dossier->numero_complet ?? $e->nom_fichier).' : '.implode(' ', $x->erreurs ?: [$x->getMessage()]);
            }
        }
        AuditService::noter('decision_lot', $lot, null, ['dossier_valide' => $valide, 'appliques' => $appliques]);

        return compact('appliques', 'refus');
    }

    public function dossierCree(ElementImport $e): Transport|AutorisationCoupe|null
    {
        $coupe = $e->donnees_extraites['crees']['coupe_id'] ?? null;

        return $e->transport_id ? Transport::find($e->transport_id) : ($coupe ? AutorisationCoupe::find($coupe) : null);
    }

    public function rejeter(ElementImport $e, string $motif, User $user, StatutElement $statut = StatutElement::Rejete): void
    {
        $this->exigerOuvert($e);
        $e->update(['statut' => $statut, 'message_erreur' => $motif, 'verifie_par' => $user->id, 'verifie_le' => now()]);
        $this->actualiser($e->lot);
    }

    /** Retient cette version : la version déjà reprise du même numéro devient le doublon. */
    public function retenir(ElementImport $e, User $user): void
    {
        $d = $e->donnees_extraites ?? [];
        $type = empty($d['type_id']) ? null : TypeAutorisation::find($d['type_id']);
        $existant = $type && ! empty($d['numero']) && ! empty($d['date_signature']) ? $this->existant($type, $d) : null;
        DB::transaction(function () use ($e, $user, $existant) {
            if ($existant) {
                if ($existant->dossier_valide === true && ! $user->can('dossier.supprimer')) {
                    throw new RegleMetier('La version déjà reprise est validée : seul l’administrateur peut la remplacer.');
                }
                // Élément repris qui a créé ce dossier : cherché en base, sans charger tous les éléments validés
                $autre = ElementImport::where('statut', 'valide')->when($existant instanceof Transport,
                    fn ($q) => $q->where('transport_id', $existant->id),
                    fn ($q) => $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(donnees_extraites, '$.crees.coupe_id')) = ?", [(string) $existant->id]))->first();
                if (! $autre) {
                    throw new RegleMetier('Ce numéro provient de l’application : il ne peut pas être remplacé.');
                }
                $this->defaire($autre);
                $autre->update(['statut' => StatutElement::Doublon, 'message_erreur' => 'Version non retenue.']);
                $this->actualiser($autre->lot);
            }
            $this->valider($e, $user);
        });
    }

    /** Supprime les enregistrements créés par un élément, jamais les originaux. */
    private function defaire(ElementImport $e): void
    {
        $crees = $e->donnees_extraites['crees'] ?? [];
        $dossier = $e->transport_id ? Transport::withTrashed()->find($e->transport_id)
            : (isset($crees['coupe_id']) ? AutorisationCoupe::withTrashed()->find($crees['coupe_id']) : null);
        $e->update(['transport_id' => null]);
        if ($dossier) {
            $disque = $this->archive->disque();
            foreach ($dossier->fichiers as $f) {
                $disque->delete($f->chemin);
                $f->delete();
            }
            $source = $dossier instanceof Transport ? $dossier->dossierSource : null;
            $dossier instanceof Transport ? $dossier->lignes()->delete() : $dossier->essences()->delete();
            $dossier->forceDelete();
            if (isset($crees['quittance_id']) && ! Transport::withTrashed()->where('quittance_id', $crees['quittance_id'])->exists()) {
                Quittance::whereKey($crees['quittance_id'])->delete();
            }
            if ($source && ! Transport::withTrashed()->where('autorisation_importation_id', $source->id)->exists() && isset($crees['source_id'])) {
                $source->lignes()->delete();
                $source->quittances()->delete();
                $source->forceDelete();
            } elseif ($source) {
                $this->quota->majStatut($source);
            }
        }
        if (isset($crees['operateur_id']) && ! AutorisationSource::withTrashed()->where('operateur_id', $crees['operateur_id'])->exists()
            && ! AutorisationCoupe::withTrashed()->where('beneficiaire_id', $crees['operateur_id'])->exists()) {
            Operateur::whereKey($crees['operateur_id'])->delete();
        }
    }

    /** Annuler ce lot supprimerait-il des dossiers validés ? */
    public function contientDesValides(LotImport $lot): bool
    {
        return $lot->elements()->where('statut', 'valide')->get()->contains(fn ($e) => $this->dossierCree($e)?->dossier_valide === true);
    }

    public function annuler(LotImport $lot): void
    {
        if ($lot->statut === 'cloture') {
            throw new RegleMetier('La migration de ce lot est clôturée.');
        }
        DB::transaction(function () use ($lot) {
            // Du plus récent au plus ancien, pour libérer les dossiers source
            foreach ($lot->elements()->where('statut', 'valide')->orderByDesc('id')->get() as $e) {
                $this->defaire($e);
                $e->update(['statut' => StatutElement::Rejete, 'message_erreur' => 'Lot annulé.']);
            }
            $lot->update(['statut' => 'annule', 'fin_le' => now()]);
            $this->recalculer(true);
        });
        $this->actualiser($lot);
        AuditService::noter('annulation_lot', $lot);
    }

    /** Cumuls et compteurs recalculés ; $abaisser ramène les compteurs au plus grand numéro restant. */
    public function recalculer(bool $abaisser = false): void
    {
        foreach (TypeAutorisation::all()->groupBy('serie_numero') as $types) {
            $porteur = $types->sortBy('id')->first();
            $numeros = collect();
            foreach ($types as $t) {
                [$classe, $colonne] = $t->famille->value === 'coupe' ? [AutorisationCoupe::class, 'type_autorisation_id'] : [Transport::class, 'type_transport_id'];
                $numeros = $numeros->concat($classe::withTrashed()->where($colonne, $t->id)->whereNotNull('numero_seq')->get(['annee', 'numero_seq']));
            }
            $annees = $porteur->remise_zero_annuelle ? $numeros->groupBy('annee') : collect([0 => $numeros]);
            foreach ($annees as $annee => $liste) {
                $this->numerotation->positionner($porteur, (int) $annee, (int) $liste->max('numero_seq'));
            }
            if ($abaisser) {
                foreach (CompteurNumero::where('type_transport_id', $porteur->id)->get() as $c) {
                    $c->update(['dernier_numero' => (int) ($annees[$c->annee] ?? collect())->max('numero_seq')]);
                }
            }
        }
        AutorisationSource::where('statut', '!=', 'annulee')->get()->each(fn ($s) => $this->quota->majStatut($s));
    }

    public function actualiser(LotImport $lot): void
    {
        $n = $lot->elements()->toBase()->selectRaw('statut, COUNT(*) n')->groupBy('statut')->pluck('n', 'statut');
        $lot->update(['total_fichiers' => $n->sum(), 'total_valides' => $n['valide'] ?? 0, 'total_a_verifier' => $n['a_verifier'] ?? 0, 'total_rejetes' => $n['rejete'] ?? 0]);
    }

    /** Synthèse par année et par type. */
    public function rapport(): array
    {
        $lignes = ElementImport::all()->groupBy(fn ($e) => (substr($e->donnees_extraites['date_signature'] ?? '', 0, 4) ?: '—').'|'.($e->type_detecte ?? '—'))
            ->sortKeys()->map(function ($g, $cle) {
                [$annee, $type] = explode('|', $cle);

                return [$annee, $type, $g->count(), $g->where('statut', StatutElement::Valide)->count(), $g->where('statut', StatutElement::Rejete)->count(),
                    $g->where('statut', StatutElement::Doublon)->count(), $g->filter(fn ($e) => $e->anomalies || $e->statut === StatutElement::Erreur)->count()];
            })->values()->all();

        // Écarts entre le « déjà transporté » lu dans le document et le cumul recalculé
        $ecarts = [];
        foreach (ElementImport::where('statut', 'valide')->whereNotNull('transport_id')->with('transport.dossierSource')->get() as $e) {
            $lu = $e->donnees_extraites['deja_lu'] ?? null;
            $t = $e->transport;
            if ($lu === null || ! $t?->dossierSource || ! $t->date_signature) {
                continue;
            }
            $calcule = (int) DB::table('lignes_transport as l')->join('transports as t', 't.id', '=', 'l.transport_id')
                ->where('t.autorisation_importation_id', $t->autorisation_importation_id)->whereNull('t.deleted_at')->whereIn('t.statut', ['valide', 'imprime'])
                ->where(fn ($q) => $q->whereNull('t.dossier_valide')->orWhere('t.dossier_valide', true))
                ->where(fn ($q) => $q->where('t.date_signature', '<', $t->date_signature)->orWhere(fn ($w) => $w->where('t.date_signature', $t->date_signature)->where('t.numero_seq', '<', $t->numero_seq)))
                ->sum('l.quantite');
            if ($calcule !== (int) $lu) {
                $ecarts[] = [$t->numero_complet, (int) $lu, $calcule];
            }
        }

        return ['lignes' => $lignes, 'ecarts' => $ecarts];
    }

    private function exigerOuvert(ElementImport $e): void
    {
        if ($e->statut === StatutElement::Valide) {
            throw new RegleMetier('Ce document est déjà repris.');
        }
        if (in_array($e->lot->statut, ['annule', 'cloture'], true)) {
            throw new RegleMetier('Ce lot n’est plus modifiable.');
        }
    }
}
