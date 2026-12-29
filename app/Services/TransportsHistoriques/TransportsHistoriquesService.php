<?php

namespace App\Services\TransportsHistoriques;

use App\Exceptions\RegleMetier;
use App\Models\{CheminTransportHistorique, FichierTransportHistorique, Parametre, ProduitTransportHistorique, TransportHistorique};
use App\Services\ArchiveService;
use App\Services\Reprise\{LecteurDoc, LecteurWord};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lecture du dossier « DRF TRANSPORT » : inventaire, lecture de chaque fichier, relevé des actes et rangement
 * d'une copie par année dans le dossier des autorisations. Les fichiers d'origine ne sont jamais modifiés.
 */
class TransportsHistoriquesService
{
    /** Rangement dans la racine des archives : TRANSPORTS/<sous-dossier du Drive>/<année>/ (les copies faites avant restent dans _TRANSPORTS_PAR_ANNEE). */
    public const RANGEMENT = \App\Services\ArchiveService::TRANSPORTS;

    private const EXTENSIONS = ['doc', 'docx', 'docm', 'rtf'];

    public function __construct(private LecteurDoc $doc, private LecteurWord $docx, private ExtracteurTransport $extracteur, private ArchiveService $archive) {}

    public function racine(): ?string
    {
        $r = trim((string) Parametre::valeur('transports_historiques_racine'));

        return $r !== '' ? rtrim(str_replace('\\', '/', $r), '/') : null;
    }

    /**
     * Sous-dossiers de la racine à lire (un par ligne, ex. « DOSSIERS_COUPE », « TRANSPORT 2014 - 2015 ») : tous leurs
     * fichiers Word sont lus. Sans liste, toute la racine est parcourue, en ne gardant que les chemins qui évoquent un
     * transport.
     *
     * @return string[]
     */
    public function dossiers(): array
    {
        return collect(preg_split('/\R/', (string) Parametre::valeur('transports_historiques_dossiers')))
            ->map(fn ($d) => trim(str_replace('\\', '/', $d), " /\t"))->filter()->unique()->values()->all();
    }

    private function exigerRacine(): string
    {
        $r = $this->racine();
        if (! $r || ! is_dir($r)) {
            throw new RegleMetier('Indiquez le dossier du Drive à lire dans Administration, Paramètres (rubrique Drive).');
        }
        foreach ($this->dossiers() as $d) {
            if (! is_dir("$r/$d")) {
                throw new RegleMetier("Le dossier « $d » est introuvable dans « $r » : vérifiez la liste des dossiers lus (Administration, Paramètres).");
            }
        }

        return $r;
    }

    /**
     * Étape 1 : liste des fichiers Word dont le chemin évoque un transport. Les copies d'un même fichier
     * (même nom, même taille, même date) ne sont lues qu'une fois.
     * $complet : contrôle aussi la taille et la date des fichiers déjà connus, pour relire ceux qui ont été
     * modifiés (plus lent sur le Drive) ; sinon seuls les nouveaux chemins sont examinés.
     *
     * @return array{trouves: int, nouveaux: int}
     */
    public function inventorier(bool $complet = true): array
    {
        $racine = $this->exigerRacine();
        $connus = CheminTransportHistorique::pluck('fichier_id', 'empreinte_chemin');
        $cles = FichierTransportHistorique::pluck('cle', 'id');
        $fichiers = $cles->flip();
        $trouves = $nouveaux = 0;
        $remplaces = [];
        $dossiers = $this->dossiers();
        $vus = [];
        foreach ($dossiers ?: [''] as $dossier) {
            $parcours = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(rtrim("$racine/$dossier", '/'), \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS),
                \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($parcours as $f) {
                $chemin = ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($racine)), '/');
                $ext = strtolower($f->getExtension());
                // Dossiers listés : tous les fichiers Word ; racine entière : seulement les chemins qui évoquent un transport
                if (! in_array($ext, self::EXTENSIONS, true) || str_starts_with($f->getFilename(), '~') || (! $dossiers && ! preg_match('/trans?p|trasp/i', $chemin))) {
                    continue;
                }
                $trouves++;
                $empreinte = sha1($chemin);
                $vus[$empreinte] = true;
                if (! $complet && $connus->has($empreinte)) {
                    continue;
                }
                $taille = $f->getSize();
                $cle = sha1(mb_strtolower($f->getFilename()).'|'.$taille.'|'.$f->getMTime());
                if ($connus->has($empreinte)) {
                    if ($cles[$connus[$empreinte]] === $cle) {
                        continue;
                    }
                    // Fichier modifié à la même place : la nouvelle version est relue
                    $remplaces[] = $connus[$empreinte];
                    CheminTransportHistorique::where('empreinte_chemin', $empreinte)->delete();
                }
                if (! $fichiers->has($cle)) {
                    $fichiers[$cle] = FichierTransportHistorique::create(['cle' => $cle, 'chemin' => $chemin, 'nom_fichier' => mb_substr($f->getFilename(), 0, 255),
                        'extension' => $ext, 'taille' => $taille, 'nb_copies' => 0, 'statut' => $ext === 'rtf' ? 'non_lu' : 'a_lire',
                        'message' => $ext === 'rtf' ? 'Format RTF non lu.' : null])->id;
                    $cles[$fichiers[$cle]] = $cle;
                    $nouveaux++;
                }
                CheminTransportHistorique::create(['fichier_id' => $fichiers[$cle], 'chemin' => $chemin, 'empreinte_chemin' => $empreinte]);
                $connus[$empreinte] = $fichiers[$cle];
            }
        }
        // Inventaire complet : les chemins qui ne sont plus sur le Drive (fichier supprimé, déplacé, dossier retiré de la
        // liste) sont oubliés ; un fichier qui n'a plus aucun exemplaire est retiré avec ses actes. Jamais si rien n'a été
        // trouvé (Drive non synchronisé).
        if ($complet && $trouves > 0) {
            $disparus = CheminTransportHistorique::pluck('fichier_id', 'empreinte_chemin')->diffKeys($vus);
            foreach ($disparus->keys()->chunk(1000) as $lot) {
                CheminTransportHistorique::whereIn('empreinte_chemin', $lot->all())->delete();
            }
            array_push($remplaces, ...$disparus->values()->all());
            // Fichier encore présent ailleurs : son chemin de référence devient un exemplaire existant
            foreach (FichierTransportHistorique::whereIn('id', $disparus->unique()->values())->whereHas('chemins')->with('chemins:id,fichier_id,chemin')->get(['id', 'chemin']) as $f) {
                if (! $f->chemins->contains('chemin', $f->chemin)) {
                    $f->update(['chemin' => $f->chemins->sortBy('chemin')->first()->chemin, 'classements' => null]);
                }
            }
        }
        // L'ancienne version d'un fichier modifié, qui n'est plus nulle part, est retirée avec ses actes
        if ($remplaces) {
            FichierTransportHistorique::whereIn('id', array_unique($remplaces))->whereDoesntHave('chemins')->get()->each->delete();
            $this->dedoublonner();
            app(AutorisationsCiteesService::class)->reconstituer();
        }
        DB::statement('UPDATE fichiers_transport_historique f SET nb_copies = (SELECT COUNT(*) FROM chemins_transport_historique c WHERE c.fichier_id = f.id)');
        Parametre::definir('tache.transports_historiques', now()->toDateTimeString(), 'taches');

        return ['trouves' => $trouves, 'nouveaux' => $nouveaux];
    }

    /** Étape 2 : lecture des fichiers en attente, dans la limite de temps donnée. Rend le nombre de fichiers lus. */
    public function lire(?int $limite = null, ?int $secondes = null, ?callable $suivi = null): int
    {
        $racine = $this->exigerRacine();
        $fin = $secondes ? microtime(true) + $secondes : null;
        $n = 0;
        foreach (FichierTransportHistorique::where('statut', 'a_lire')->orderBy('id')->when($limite, fn ($q) => $q->limit($limite))->lazyById(100) as $f) {
            if ($fin && microtime(true) > $fin) {
                break;
            }
            $this->lireFichier($f, $racine);
            $n++;
            if ($suivi && $n % 50 === 0) {
                $suivi($n);
            }
        }
        $this->dedoublonner();
        // Nouveaux actes : autorisations de coupe et d'importation citées, quittances et quotas recalculés
        if ($n > 0) {
            app(AutorisationsCiteesService::class)->reconstituer();
        }

        return $n;
    }

    public function lireFichier(FichierTransportHistorique $f, ?string $racine = null): void
    {
        $racine ??= $this->exigerRacine();
        try {
            $contenu = @file_get_contents("$racine/{$f->chemin}");
            if ($contenu === false) {
                throw new RegleMetier('Fichier introuvable ou non synchronisé.');
            }
            $ancien = $f->extension === 'doc' || str_starts_with($contenu, "\xD0\xCF\x11\xE0");
            $lu = $ancien ? $this->doc->lire($contenu) : $this->docx->lire($contenu);
            $dates = $ancien ? $this->doc->dates($contenu) : $this->docx->dates($contenu);
            $actes = $this->extracteur->actes($lu['paragraphes']);
        } catch (\Throwable $x) {
            $f->update(['statut' => 'illisible', 'message' => mb_substr($x->getMessage(), 0, 500), 'lu_le' => now(), 'sha256' => isset($contenu) && $contenu !== false ? hash('sha256', $contenu) : null]);

            return;
        }

        DB::transaction(function () use ($f, $contenu, $dates, $actes) {
            $f->actes()->delete();
            $f->update(['sha256' => hash('sha256', $contenu), 'date_creation' => $dates['cree'], 'date_modification' => $dates['modifie'],
                'statut' => $actes ? 'lu' : 'sans_transport', 'message' => $actes ? null : 'Aucune autorisation de transport dans ce fichier.',
                'nb_actes' => count($actes), 'lu_le' => now()]);
            foreach ($actes as $a) {
                [$annee, $date, $source] = $this->annee($a, $f);
                $acte = TransportHistorique::create(collect($a)->except(['produits_lignes'])->all() + [
                    'fichier_id' => $f->id, 'annee' => $annee, 'date_reference' => $date, 'annee_source' => $source,
                    'prefecture_id' => \App\Services\DirectionService::prefectureId($a['prefecture'] ?? null)]);
                foreach ($a['produits'] as $p) {
                    ProduitTransportHistorique::create(['transport_historique_id' => $acte->id] + $p);
                }
                // Type d'autorisation de transport, d'après le titre puis les produits : l'acte apparaît dans son menu
                $acte->update(['type_transport_id' => app(TypeTransportService::class)->pour($acte)]);
            }
        });
        \App\Support\CacheDrive::oublier(); // les statistiques du Drive sont recalculées
    }

    /**
     * Année de l'acte : date de signature ; sinon la pièce la plus récente qu'il cite (l'acte la suit) ;
     * sinon la date d'enregistrement du fichier ; sinon une année lue dans le nom du dossier.
     *
     * @return array{0: ?int, 1: ?string, 2: ?string}
     */
    public function annee(array $a, FichierTransportHistorique $f): array
    {
        if ($a['date_signature']) {
            return [(int) substr($a['date_signature'], 0, 4), $a['date_signature'], 'signature'];
        }
        $piece = collect($a['pieces'])->pluck('date')->filter(fn ($d) => $d >= '1990-01-01' && $d <= today()->toDateString())->max();
        if ($piece) {
            return [(int) substr($piece, 0, 4), $piece, 'piece'];
        }
        $fichier = collect([$f->date_modification?->toDateString(), $f->date_creation?->toDateString()])->filter()->first();
        if ($fichier) {
            return [(int) substr($fichier, 0, 4), $fichier, 'fichier'];
        }
        if (preg_match_all('/(?<!\d)(199\d|20[0-4]\d)(?!\d)/', $f->chemin, $m)) {
            return [(int) end($m[1]), null, 'dossier'];
        }

        return [null, null, null];
    }

    /** Un même acte présent dans plusieurs fichiers n'est compté qu'une fois : le premier lu est retenu. */
    public function dedoublonner(): void
    {
        \Illuminate\Support\Facades\Cache::forget('menu.types_avec_documents');
        $premiers = [];
        TransportHistorique::whereIn('statut', ['retenu', 'doublon'])->orderBy('id')->select(['id', 'signature', 'statut', 'doublon_de'])
            ->chunkById(2000, function ($actes) use (&$premiers) {
                foreach ($actes as $a) {
                    $original = $premiers[$a->signature] ??= $a->id;
                    $statut = $original === $a->id ? 'retenu' : 'doublon';
                    $doublonDe = $original === $a->id ? null : $original;
                    if ($a->statut !== $statut || $a->doublon_de !== $doublonDe) {
                        TransportHistorique::whereKey($a->id)->update(['statut' => $statut, 'doublon_de' => $doublonDe]);
                    }
                }
            });
        \App\Support\CacheDrive::oublier();
    }

    /**
     * Étape 3 : copie de chaque fichier lu dans TRANSPORTS/<sous-dossier du Drive>/<année>/ du dossier des autorisations,
     * une copie pour chaque année où le fichier a des actes (un fichier d'opérateur couvre souvent plusieurs années).
     * L'original n'est jamais modifié. Rend le nombre de fichiers rangés.
     */
    public function classer(?int $secondes = null): int
    {
        $racine = $this->exigerRacine();
        $disque = $this->archive->disque();
        $fin = $secondes ? microtime(true) + $secondes : null;
        $n = 0;
        $q = FichierTransportHistorique::where('statut', 'lu')->whereNull('classements')
            ->whereHas('actes', fn ($a) => $a->where('statut', 'retenu'))->with(['actes' => fn ($a) => $a->where('statut', 'retenu')->select('id', 'fichier_id', 'annee')]);
        foreach ($q->lazyById(100) as $f) {
            if ($fin && microtime(true) > $fin) {
                break;
            }
            $contenu = @file_get_contents("$racine/{$f->chemin}");
            if ($contenu === false) {
                continue; // pas encore synchronisé : repris au passage suivant
            }
            $sousDossier = Str::of(AutorisationsCiteesService::dossierDrive($f->chemin))->ascii()->replaceMatches('/[^A-Za-z0-9 ,\-\(\)\.]/', ' ')->squish()->trim(' .');
            $nom = pathinfo($f->nom_fichier, PATHINFO_FILENAME);
            $copies = [];
            foreach ($f->actes->pluck('annee')->unique()->sort()->values() as $annee) {
                $dossier = self::RANGEMENT.'/'.($sousDossier->isEmpty() ? 'Sans dossier' : $sousDossier).'/'.($annee ?: 'Sans année');
                $cible = "$dossier/{$f->nom_fichier}";
                for ($i = 2; $disque->exists($cible); $i++) {
                    $cible = "$dossier/$nom ($i).{$f->extension}";
                }
                $disque->put($cible, $contenu);
                $copies[] = $cible;
            }
            $f->update(['classements' => $copies, 'chemin_classe' => $copies[0] ?? null]);
            $n++;
        }

        return $n;
    }

    public function restants(): int
    {
        return FichierTransportHistorique::where('statut', 'a_lire')->count();
    }

    /** Contenu d'origine d'un fichier, lu dans le dossier source (jamais modifié). */
    public function contenu(FichierTransportHistorique $f): string
    {
        $racine = $this->exigerRacine();
        $chemin = realpath("$racine/{$f->chemin}");
        if (! $chemin || ! str_starts_with(str_replace('\\', '/', $chemin), str_replace('\\', '/', realpath($racine)).'/')) {
            abort(404);
        }

        return file_get_contents($chemin);
    }
}
