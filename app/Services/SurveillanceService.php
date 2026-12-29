<?php

namespace App\Services;

use App\Jobs\AnalyserLot;
use App\Enums\StatutElement;
use App\Models\{ElementImport, FichierSurveille, Parametre, TypeAutorisation, User};
use App\Services\Reprise\RepriseService;
use App\Services\TransportsHistoriques\TransportsHistoriquesService;

/**
 * Surveillance des dossiers du Drive : tout fichier Word ajouté est détecté et pris en charge à chaque passage ;
 * un fichier modifié à la même place l'est au passage complet de la nuit.
 *  - dossier des coupes (« DOSSIERS_COUPE ») : les nouveaux fichiers forment un lot de reprise, analysé puis proposé à l'agent ;
 *  - dossier des anciens transports (« DRF TRANSPORT ») : les nouveaux fichiers sont lus, leurs actes relevés et une copie rangée par année.
 * Les fichiers d'origine ne sont jamais modifiés.
 */
class SurveillanceService
{
    private const EXTENSIONS = ['doc', 'docx', 'docm'];

    public function __construct(private RepriseService $reprise, private TransportsHistoriquesService $transports, private ArchiveService $archive) {}

    public function racineCoupes(): ?string
    {
        return $this->racinesCoupes()[0] ?? null;
    }

    /**
     * Dossiers des coupes surveillés, un par ligne (ex. DOSSIERS_COUPE, puis le sous-dossier « AUTORISATION DE COUPE »
     * du dossier des transports).
     *
     * @return string[]
     */
    public function racinesCoupes(): array
    {
        return collect(preg_split('/\R/', (string) Parametre::valeur('coupes_surveillees_racine')))
            ->map(fn ($r) => rtrim(str_replace('\\', '/', trim($r)), '/'))->filter()->unique()->values()->all();
    }

    /** @return array{coupes: ?array, transports: ?array} */
    public function executer(bool $complet = false, ?callable $suivi = null): array
    {
        // Un seul passage à la fois (le passage rapide et celui de la nuit ne se chevauchent pas)
        $verrou = \Illuminate\Support\Facades\Cache::lock('drf-surveillance', 3 * 3600);
        if (! $verrou->get()) {
            return ['coupes' => null, 'transports' => null, 'occupe' => true];
        }
        try {
            return $this->passage($complet, $suivi);
        } finally {
            $verrou->release();
        }
    }

    private function passage(bool $complet, ?callable $suivi): array
    {
        $resultat = ['coupes' => null, 'transports' => null];
        foreach ($this->racinesCoupes() as $rang => $racine) {
            if (! is_dir($racine)) {
                continue;
            }
            // Le premier dossier garde ses chemins relatifs ; les suivants sont préfixés de leur nom (pas de collision)
            $r = $this->coupes($racine, $complet, 50 * 60, $rang > 0 ? basename($racine) : null);
            $resultat['coupes'] = $resultat['coupes'] === null ? $r : [
                'nouveaux' => $resultat['coupes']['nouveaux'] + $r['nouveaux'], 'ajoutes' => $resultat['coupes']['ajoutes'] + $r['ajoutes'],
                'deja' => $resultat['coupes']['deja'] + $r['deja'], 'lots' => array_merge($resultat['coupes']['lots'], $r['lots'])];
        }
        if ($resultat['coupes'] !== null) {
            $resultat['coupes'] += ['ranges' => $this->classerCoupes(10 * 60)];
            $suivi && $suivi('coupes', $resultat['coupes']);
        }
        $racine = $this->transports->racine();
        if ($racine && is_dir($racine)) {
            $inventaire = $this->transports->inventorier($complet);
            // Lecture bornée dans le temps : le reste est repris au passage suivant
            $lus = $this->transports->restants() ? $this->transports->lire(null, 10 * 60) : 0;
            $ranges = $this->transports->classer(5 * 60); // reprend aussi les fichiers pas encore rangés
            $resultat['transports'] = ['nouveaux' => $inventaire['nouveaux'], 'lus' => $lus, 'ranges' => $ranges, 'restants' => $this->transports->restants()];
            $suivi && $suivi('transports', $resultat['transports']);
        }
        Parametre::definir('tache.surveillance', now()->toDateTimeString(), 'taches');

        return $resultat;
    }

    /**
     * Fichiers Word du dossier des coupes jamais vus (ou modifiés depuis) : ceux qui ne sont pas déjà dans
     * l'application sont ajoutés à un lot de reprise par sous-dossier, puis mis en analyse.
     *
     * @return array{nouveaux: int, ajoutes: int, deja: int, lots: int[]}
     */
    public function coupes(string $racine, bool $complet = false, ?int $secondes = 50 * 60, ?string $prefixe = null): array
    {
        $fin = $secondes ? microtime(true) + $secondes : null;
        $vus = FichierSurveille::where('source', 'coupes')->pluck('id', 'cle');
        // Passage rapide : un chemin déjà vu n'est pas réexaminé (la taille et la date coûtent cher sur le Drive)
        $chemins = $complet ? collect() : FichierSurveille::where('source', 'coupes')->pluck('chemin')->flip();
        $nom = basename($racine);
        $lots = [];
        $nouveaux = $ajoutes = $deja = 0;
        $parcours = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS),
            \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($parcours as $f) {
            if ($fin && microtime(true) > $fin) {
                break; // la suite est reprise au passage suivant
            }
            $dansRacine = ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($racine)), '/');
            $relatif = ($prefixe ? "$prefixe/" : '').$dansRacine;
            if (! in_array(strtolower($f->getExtension()), self::EXTENSIONS, true) || str_starts_with($f->getFilename(), '~')) {
                continue;
            }
            if ($chemins->has(mb_substr($relatif, 0, 1000))) {
                continue;
            }
            $cle = sha1(mb_strtolower($relatif).'|'.$f->getSize().'|'.$f->getMTime());
            if ($vus->has($cle)) {
                continue;
            }
            $contenu = @file_get_contents($f->getPathname());
            if ($contenu === false) {
                continue; // pas encore synchronisé : repris au passage suivant
            }
            $nouveaux++;
            $vus[$cle] = true;
            $sha = hash('sha256', $contenu);
            $ligne = ['source' => 'coupes', 'cle' => $cle, 'chemin' => mb_substr($relatif, 0, 1000), 'taille' => $f->getSize(), 'sha256' => $sha, 'vu_le' => now(),
                'modifie_le' => \Illuminate\Support\Carbon::createFromTimestamp($f->getMTime(), config('app.timezone'))];
            // Déjà dans un lot de reprise, ou copie d'un fichier vu dans ce passage
            if (ElementImport::where('sha256', $sha)->exists()) {
                $deja++;
                FichierSurveille::create($ligne + ['resultat' => 'deja_present']);

                continue;
            }
            $dossier = str_contains($dansRacine, '/') ? strtok($dansRacine, '/') : $nom;
            $lot = $lots[$dossier] ??= $this->reprise->ouvrirLot("$nom / $dossier (surveillance du ".now()->format('d/m/Y').')', $this->compteSysteme());
            $element = $this->reprise->ajouterAuLot($lot, "$nom/$dansRacine", $contenu);
            FichierSurveille::create($ligne + ['resultat' => 'ajoute', 'lot_id' => $lot->id, 'element_id' => $element?->id]);
            $ajoutes++;
        }
        foreach ($lots as $lot) {
            $this->reprise->actualiser($lot);
            AnalyserLot::dispatch($lot->id);
        }

        return ['nouveaux' => $nouveaux, 'ajoutes' => $ajoutes, 'deja' => $deja, 'lots' => collect($lots)->pluck('id')->all()];
    }

    /**
     * Range une copie de chaque fichier de coupe repris, une fois analysé, dans COUPES/<type>/<année>/ du dossier
     * des autorisations. Type et année viennent de l'analyse ; à défaut : « A_CLASSER » et l'année du fichier.
     */
    public function classerCoupes(?int $secondes = null): int
    {
        // La tâche d'analyse et le passage de surveillance peuvent ranger en même temps : un seul à la fois
        $verrou = \Illuminate\Support\Facades\Cache::lock('drf-classement-coupes', 3600);
        if (! $verrou->get()) {
            return 0;
        }
        try {
            return $this->ranger($secondes);
        } finally {
            $verrou->release();
        }
    }

    private function ranger(?int $secondes): int
    {
        $fin = $secondes ? microtime(true) + $secondes : null;
        $disque = $this->archive->disque();
        $n = 0;
        $attente = FichierSurveille::where('source', 'coupes')->where('resultat', 'ajoute')->whereNull('chemin_classe')->whereNotNull('element_id')
            ->whereHas('element', fn ($q) => $q->whereNotIn('statut', [StatutElement::AAnalyser->value]))->with('element');
        foreach ($attente->lazyById(200) as $f) {
            if ($fin && microtime(true) > $fin) {
                break;
            }
            $e = $f->element;
            $modele = $e->type_detecte ? TypeAutorisation::where('code', $e->type_detecte)->first() : null;
            $type = $modele?->code ?? 'A_CLASSER';
            $date = $e->donnees_extraites['date_signature'] ?? null;
            $annee = $date ? substr($date, 0, 4) : ($f->modifie_le?->format('Y') ?? 'Sans année');
            // Un acte reconnu comme transport va avec les transports, comme les documents établis par l'application.
            $famille = $modele ? ArchiveService::dossierFamille($modele) : ArchiveService::COUPES;
            $dossier = "$famille/$type/$annee";
            // Acte validé : à côté du document établi par l'application, dans le dossier du type et de l'année retenus
            if ($e->statut === StatutElement::Valide && ($acte = $this->reprise->dossierCree($e))?->chemin_archive) {
                $dossier = dirname($acte->chemin_archive);
            }
            $info = pathinfo($e->nom_fichier);
            $cible = "$dossier/{$e->nom_fichier}";
            for ($i = 2; $disque->exists($cible); $i++) {
                $cible = "$dossier/{$info['filename']} ($i).".($info['extension'] ?? 'docx');
            }
            $disque->put($cible, $this->reprise->original($e));
            $f->update(['chemin_classe' => $cible]);
            \Illuminate\Support\Facades\Cache::forget(\App\Services\ActesDriveService::CACHE);
            $n++;
        }

        return $n;
    }

    /**
     * Validation automatique des actes de coupe d'un lot de la surveillance (paramètre « surveillance_validation_auto »),
     * du plus ancien au plus récent. La date manquante est celle du fichier ; le numéro n'est repris que s'il
     * figure dans le document, sinon l'acte reste sans numéro (jamais inventé). Restent à vérifier par l'agent : type non reconnu, transport, bénéficiaire non lu,
     * ou refus de la validation. Un acte identique à un acte déjà enregistré (même type, bénéficiaire, quantités et
     * lieu) est écarté comme doublon. Les dossiers créés sont marqués « non vérifiés ».
     *
     * @return array{valides: int, doublons: int, a_verifier: int}
     */
    public function validerAutomatiquement(\App\Models\LotImport $lot): array
    {
        $r = ['valides' => 0, 'doublons' => 0, 'a_verifier' => 0];
        if (! Parametre::valeur('surveillance_validation_auto') || ! ($this->reprise->options($lot)['surveillance'] ?? false)) {
            return $r;
        }
        $user = $lot->lanceur ?? $this->compteSysteme();
        $elements = $lot->elements()->where('statut', StatutElement::AVerifier->value)->get()
            ->map(fn (ElementImport $e) => [$e, $this->reprise->proposition($e, $e->donnees_extraites ?? [])['date_signature']])
            ->sortBy(fn ($x) => $x[1].sprintf('%09d', $x[0]->id));
        foreach ($elements as [$e, $date]) {
            $d = $e->donnees_extraites ?? [];
            $type = empty($d['type_id']) ? null : TypeAutorisation::find($d['type_id']);
            if (! $type || $type->famille->value !== 'coupe' || empty($d['operateur'])) {
                $r['a_verifier']++;

                continue;
            }
            if (! empty($d['nb_pieds']) && ! empty($d['volume_m3']) && ($pareil = $this->acteIdentique($type, $d))) {
                $this->reprise->rejeter($e, 'Doublon de l’acte '.($pareil->numero_complet ?? 'n° '.$pareil->id).'.', $user, StatutElement::Doublon);
                $r['doublons']++;

                continue;
            }
            // Champs trop longs pour être des valeurs (lecture débordante) : laissés vides
            foreach (['telephone' => 30, 'qualite' => 60, 'prefecture' => 100, 'region' => 100, 'commune' => 150, 'lieu_dit' => 150, 'domicile' => 200] as $c => $max) {
                if (mb_strlen((string) ($d[$c] ?? '')) > $max) {
                    $d[$c] = null;
                }
            }
            // Date lue, sinon celle du fichier ; numéro seulement s'il figure dans le document (jamais inventé)
            $e->update(['donnees_extraites' => array_merge($d, ['date_signature' => $d['date_signature'] ?? $date, 'dossier_valide' => true])]);
            try {
                $this->reprise->valider($e->refresh(), $user, false);
                $r['valides']++;
            } catch (\Throwable $x) {
                report($x);
                $e->refresh()->update(['anomalies' => array_values(array_merge($e->anomalies ?? [], [mb_substr($x->getMessage(), 0, 200)]))]);
                $r['a_verifier']++;
            }
        }

        return $r;
    }

    private function acteIdentique(TypeAutorisation $type, array $d): ?\App\Models\AutorisationCoupe
    {
        return \App\Models\AutorisationCoupe::where('type_autorisation_id', $type->id)
            ->whereHas('beneficiaire', fn ($q) => $q->where('raison_sociale', $d['operateur']))
            ->where('nb_pieds', $d['nb_pieds'])->where('volume_m3', $d['volume_m3'])
            ->when(isset($d['superficie_ha']), fn ($q) => $q->where('superficie_ha', $d['superficie_ha']))
            ->when(! empty($d['lieu_dit']), fn ($q) => $q->where('lieu_dit', $d['lieu_dit']))
            ->where('statut', '!=', 'annule')->first();
    }

    /** Les lots de la surveillance sont rattachés au premier administrateur. */
    private function compteSysteme(): User
    {
        return User::role('administrateur')->orderBy('id')->first() ?? User::orderBy('id')->firstOrFail();
    }
}
