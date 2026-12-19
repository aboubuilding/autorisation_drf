<?php

namespace App\Services\Reprise;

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
        private LibreOffice $office, private NumerotationService $numerotation, private QuotaService $quota) {}

    /** Dossiers de l'arborescence proposables comme source. */
    public function dossiers(): array
    {
        $liste = collect($this->archive->disque()->allDirectories())
            ->reject(fn ($d) => str_starts_with($d, '_') && ! str_starts_with($d, '_ANCIENS'))->sort()->values();

        return $liste->combine($liste)->all();
    }

    public function compter(string $dossier): array
    {
        $ext = collect($this->archive->disque()->allFiles($dossier))->countBy(fn ($f) => match (strtolower(pathinfo($f, PATHINFO_EXTENSION))) {
            'doc' => '.doc', 'docx' => '.docx', default => 'autres',
        });

        return ['.doc' => $ext['.doc'] ?? 0, '.docx' => $ext['.docx'] ?? 0, 'autres' => $ext['autres'] ?? 0];
    }

    /** Étape 1 : parcours récursif, empreintes, doublons exacts, copie intacte des originaux. */
    public function inventorier(string $dossier, array $options, User $user): LotImport
    {
        $disque = $this->archive->disque();
        $fichiers = $disque->allFiles($dossier);
        if (! $fichiers) {
            throw new RegleMetier('Aucun fichier dans ce dossier.');
        }
        $lot = LotImport::create(['dossier_source' => $dossier, 'lance_par' => $user->id, 'debut_le' => now(), 'statut' => 'inventaire']);
        $doublons = [];
        foreach ($fichiers as $chemin) {
            $contenu = $disque->get($chemin);
            $sha = hash('sha256', $contenu);
            if ($lot->elements()->where('sha256', $sha)->exists()) {
                $doublons[] = $chemin;

                continue;
            }
            $ext = mb_substr(strtolower(pathinfo($chemin, PATHINFO_EXTENSION)), 0, 10);
            $disque->put(self::HISTORIQUE."/lot-{$lot->id}/$chemin", $contenu);
            $dejaRepris = ElementImport::where('sha256', $sha)->where('statut', 'valide')->exists();
            $lisible = in_array($ext, ['doc', 'docx'], true);
            $lot->elements()->create([
                'chemin' => $chemin, 'nom_fichier' => basename($chemin), 'extension' => $ext, 'sha256' => $sha,
                'statut' => $dejaRepris ? StatutElement::Doublon : ($lisible ? StatutElement::AAnalyser : StatutElement::Rejete),
                'message_erreur' => $dejaRepris ? 'Fichier déjà repris dans un lot précédent.' : ($lisible ? null : 'Format non lu (ni .doc ni .docx).'),
            ]);
        }
        $lot->update(['notes' => json_encode($options + ['doublons_exacts' => $doublons], JSON_UNESCAPED_UNICODE)]);
        $this->actualiser($lot);

        return $lot;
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
                if ($e->score_confiance >= $seuil && ! $e->anomalies) {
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

        return $classe::where('annee', (int) substr($d['date_signature'], 0, 4))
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
        $requis = ['numero' => 'le numéro', 'date_signature' => 'la date', 'operateur' => $coupe ? 'le bénéficiaire' : 'l’opérateur']
            + ($coupe ? [] : ['reference' => 'l’importation', 'lignes' => 'les quantités']);
        if (! $type) {
            throw new RegleMetier('Choisissez le type.');
        }
        foreach ($requis as $cle => $libelle) {
            if (empty($d[$cle])) {
                throw new RegleMetier("Renseignez $libelle.");
            }
        }

        DB::transaction(function () use ($e, $d, $type, $coupe, $user, $verifie) {
            if ($this->existant($type, $d)) {
                throw new RegleMetier('Numéro déjà existant.');
            }
            $date = Carbon::parse($d['date_signature']);
            $crees = [];
            $operateur = Operateur::firstOrCreate(['raison_sociale' => $d['operateur']], ['type_personne' => 'etablissement']);
            if ($operateur->wasRecentlyCreated) {
                $crees['operateur_id'] = $operateur->id;
            }
            $commun = ['annee' => $date->year, 'numero_seq' => (int) $d['numero'], 'numero_complet' => $this->numerotation->formater($type, (int) $d['numero']),
                'statut' => StatutDossier::Valide, 'date_signature' => $date, 'source' => SourceDonnee::Importe, 'verifie' => $verifie,
                'valide_par' => $user->id, 'valide_le' => $date, 'created_by' => $user->id,
                'date_expiration' => $type->validite_jours ? $date->copy()->addDays($type->validite_jours) : null];

            if ($coupe) {
                $dossier = AutorisationCoupe::create($commun + ['type_autorisation_id' => $type->id, 'beneficiaire_id' => $operateur->id, 'nb_pieds' => $d['nb_pieds'] ?? null]);
                $crees['coupe_id'] = $dossier->id;
            } else {
                $source = AutorisationSource::where('reference', $d['reference'])->first();
                if (! $source) {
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
                        ['autorisation_importation_id' => $source->id, 'date_quittance' => $d['date_quittance'] ?? $date]);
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
            $this->numerotation->positionner($type, $date->year, (int) $d['numero']);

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
                $autre = ElementImport::where('statut', 'valide')->get()->first(fn ($x) => $existant instanceof Transport
                    ? $x->transport_id === $existant->id : ($x->donnees_extraites['crees']['coupe_id'] ?? null) === $existant->id);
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
            if ($lu === null || ! $t?->dossierSource) {
                continue;
            }
            $calcule = (int) DB::table('lignes_transport as l')->join('transports as t', 't.id', '=', 'l.transport_id')
                ->where('t.autorisation_importation_id', $t->autorisation_importation_id)->whereNull('t.deleted_at')->whereIn('t.statut', ['valide', 'imprime'])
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
            throw new RegleMetier('Ce document est déjà validé.');
        }
        if (in_array($e->lot->statut, ['annule', 'cloture'], true)) {
            throw new RegleMetier('Ce lot n’est plus modifiable.');
        }
    }
}
