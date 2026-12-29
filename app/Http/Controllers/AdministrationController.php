<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetier;
use App\Models\{JournalAudit, Parametre, Transport, AutorisationCoupe, TypeAutorisation, User};
use App\Services\{ArchiveService, AuditService, ExportService, LibreOffice, SauvegardeService};
use App\Services\Document\{BalisesService, DocumentService, ModeleService, MoteurBlade, MoteurWord};
use App\Support\{Format, Liste};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, DB, Route};

class AdministrationController extends Controller
{
    /** clé => [libellé, type de champ, règles, options] */
    public const PARAMETRES = [
        'Poste' => [
            'poste_code' => ['Code du poste', 'text', 'required|string|max:40'],
            'mode' => ['Mode de déploiement', 'select', 'required|in:poste,serveur,central', ['poste' => 'A — Poste isolé', 'serveur' => 'B — Serveur', 'central' => 'C — Instance centrale']],
        ],
        'Drive' => [
            'archive_driver' => ['Mode d’accès', 'select', 'required|in:local,gdrive', ['local' => 'Dossier synchronisé', 'gdrive' => 'API Google Drive']],
            'archive_racine' => ['Dossier racine (vide : valeur du fichier .env)', 'text', 'nullable|string|max:500'],
            'inbox_scan_minutes' => ['Lecture de la boîte de dépôt (minutes)', 'number', 'required|integer|min:1|max:59'],
            'depot_taille_max_mo' => ['Taille maximale d’un dépôt (Mo)', 'number', 'required|integer|min:1|max:100'],
            'archive_dossier_classement' => ['Sous-dossier par classement', 'select', 'required|in:0,1', ['0' => 'Non', '1' => 'Oui']],
            'archive_docx' => ['Déposer aussi le Word', 'select', 'required|in:0,1', ['0' => 'Non', '1' => 'Oui']],
            'transports_historiques_racine' => ['Dossier du Drive où lire les autorisations de transport (lu sans être modifié)', 'text', 'nullable|string|max:500'],
            'transports_historiques_dossiers' => ['Sous-dossiers lus pour les transports (un par ligne ; vide : tout le dossier)', 'textarea', 'nullable|string|max:2000'],
            'coupes_surveillees_racine' => ['Dossiers des coupes surveillés (un par ligne ; nouveaux fichiers repris)', 'textarea', 'nullable|string|max:2000'],
            'surveillance_minutes' => ['Surveillance des dossiers (minutes)', 'number', 'nullable|integer|min:5|max:59'],
            'surveillance_validation_auto' => ['Surveillance : nouveaux actes de coupe', 'select', 'nullable|in:0,1', ['0' => 'À vérifier par l’agent', '1' => 'Validés automatiquement']],
        ],
        'Règles' => [
            'validite_jours_defaut' => ['Validité par défaut (jours)', 'number', 'required|integer|min:1|max:3650'],
            'seuil_alerte_quota' => ['Seuil d’alerte de quota', 'number', 'required|integer|min:0'],
            'seuil_alerte_mode' => ['Unité du seuil', 'select', 'required|in:pourcentage,quantite', ['pourcentage' => 'Pourcentage', 'quantite' => 'Quantité']],
            'reprise_seuil_auto' => ['Reprise : score de validation automatique (101 : jamais)', 'number', 'required|integer|min:0|max:101'],
        ],
        'Direction' => [
            'ville' => ['Ville de signature', 'text', 'required|string|max:80'],
            'direction_adresse' => ['Adresse', 'text', 'nullable|string|max:255'],
            'direction_boite_postale' => ['Boîte postale', 'text', 'nullable|string|max:80'],
            'direction_telephone' => ['Téléphone', 'text', 'nullable|string|max:80'],
            'direction_fax' => ['Fax', 'text', 'nullable|string|max:80'],
            'direction_email' => ['Courriel', 'email', 'nullable|email|max:120'],
        ],
    ];

    private function defaut(string $cle): mixed
    {
        return match ($cle) {
            'poste_code', 'mode', 'archive_driver', 'inbox_scan_minutes' => config("drf.$cle"),
            default => null,
        };
    }

    // --- Modèles de documents

    public function modeles(ModeleService $modeles, DocumentService $documents)
    {
        $this->authorize('referentiels.gerer');

        return view('administration.modeles', ['types' => TypeAutorisation::orderBy('libelle')->get(), 'modeles' => $modeles,
            'moteur' => config('drf.document_engine'), 'decalage' => $documents->decalage('defaut'),
            'balises' => ['Communes' => BalisesService::COMMUNES, 'Transport' => BalisesService::TRANSPORT, 'Coupe et dégagement' => BalisesService::COUPE]]);
    }

    public function televerser(Request $r, TypeAutorisation $type, ModeleService $modeles)
    {
        $this->authorize('referentiels.gerer');
        $r->validate(['fichier' => ['required', 'file', 'max:5120', 'extensions:docx,html,htm']], [], ['fichier' => 'modèle']);
        $manquantes = $modeles->televerser($type, $r->file('fichier'));
        AuditService::noter('modele_televerse', $type);

        return $this->ok($manquantes ? 'Modèle téléversé. Balises manquantes : '.implode(', ', $manquantes).'. Il n’est pas encore activé.' : 'Modèle téléversé : aucune balise essentielle manquante.');
    }

    public function activer(Request $r, TypeAutorisation $type, ModeleService $modeles)
    {
        $this->authorize('referentiels.gerer');
        $modeles->activer($type, $r->integer('version'));
        AuditService::noter('modele_active', $type, null, ['version' => $r->integer('version')]);

        return $this->ok($r->integer('version') ? 'Version activée.' : 'Gabarit d’origine rétabli.');
    }

    /** Page d'essai avec des données fictives. */
    public function essai(Request $r, TypeAutorisation $type, ModeleService $modeles, BalisesService $balises, MoteurBlade $blade, MoteurWord $word, LibreOffice $office)
    {
        $this->authorize('referentiels.gerer');
        if ($r->filled('version')) {
            $v = collect($modeles->versions($type))->firstWhere('version', $r->integer('version')) ?? abort(404);
            $type->modele_document = $v['chemin']; // aperçu sans activation
        }
        $b = $balises->essai($type);
        $docx = str_ends_with((string) $type->modele_document, '.docx') || config('drf.document_engine') === 'word';
        if (! $docx) {
            return response($blade->pdf($type, $b), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']);
        }
        $contenu = $word->docx($type, $b);
        if ($office->disponible()) {
            return response($office->convertir($contenu, 'docx', 'pdf'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']);
        }

        return response($contenu, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => "attachment; filename=\"essai-{$type->code}.docx\""]);
    }

    public function decalage(Request $r)
    {
        $this->authorize('referentiels.gerer');
        $data = $r->validate(['x' => ['required', 'numeric', 'between:-30,30'], 'y' => ['required', 'numeric', 'between:-30,30']]);
        Parametre::definir('decalage.defaut', json_encode($data), 'impression');

        return $this->ok('Décalage enregistré.');
    }

    // --- Paramètres

    public function parametres()
    {
        $this->authorize('admin.gerer');
        $valeurs = [];
        foreach (self::PARAMETRES as $champs) {
            foreach ($champs as $cle => $def) {
                $valeurs[$cle] = Parametre::valeur($cle) ?? $this->defaut($cle);
            }
        }

        return view('administration.parametres', ['groupes' => self::PARAMETRES, 'valeurs' => $valeurs]);
    }

    public function enregistrerParametres(Request $r)
    {
        $this->authorize('admin.gerer');
        $regles = $noms = [];
        foreach (self::PARAMETRES as $champs) {
            foreach ($champs as $cle => $def) {
                $regles[$cle] = explode('|', $def[2]);
                $noms[$cle] = $def[0];
            }
        }
        $data = $r->validate($regles, [], $noms);
        if (! empty($data['archive_racine']) && $data['archive_driver'] === 'local' && ! is_dir($data['archive_racine'])) {
            throw new RegleMetier('Le dossier racine n’existe pas sur ce poste.');
        }
        if (! empty($data['transports_historiques_racine']) && ! is_dir($data['transports_historiques_racine'])) {
            throw new RegleMetier('Le dossier du Drive des autorisations de transport n’existe pas sur ce poste.');
        }
        foreach (preg_split('/\R/', (string) ($data['transports_historiques_dossiers'] ?? '')) as $d) {
            if (trim($d) !== '' && ! is_dir(rtrim((string) ($data['transports_historiques_racine'] ?? ''), '\\/').'/'.trim($d))) {
                throw new RegleMetier('Le sous-dossier « '.trim($d).' » n’existe pas dans le dossier du Drive des transports.');
            }
        }
        foreach (preg_split('/\R/', (string) ($data['coupes_surveillees_racine'] ?? '')) as $d) {
            if (trim($d) !== '' && ! is_dir(trim($d))) {
                throw new RegleMetier('Le dossier des coupes « '.trim($d).' » n’existe pas sur ce poste.');
            }
        }
        $avant = [];
        foreach ($data as $cle => $valeur) {
            $avant[$cle] = Parametre::valeur($cle);
            Parametre::definir($cle, (string) $valeur, 'application');
        }
        AuditService::noter('parametres', null, array_diff_assoc($avant, $data), array_diff_assoc($data, $avant));

        return $this->ok('Paramètres enregistrés.');
    }

    public function testerArchive(Request $r, ArchiveService $archive)
    {
        $this->authorize('admin.gerer');
        try {
            if ($r->query('test') === 'ecriture') {
                $chemin = '_test-ecriture.tmp';
                $archive->disque()->put($chemin, 'test');
                $ok = $archive->disque()->get($chemin) === 'test';
                $archive->disque()->delete($chemin);
                if (! $ok) {
                    throw new \RuntimeException('Le fichier relu diffère.');
                }

                return $this->ok('Écriture et relecture réussies dans le dossier d’archive.');
            }
            $n = count($archive->disque()->directories());

            return $this->ok("Connexion réussie : $n dossier(s) à la racine.");
        } catch (\Throwable $e) {
            throw new RegleMetier('Échec : '.mb_substr($e->getMessage(), 0, 300));
        }
    }

    // --- Journal d'audit (lecture seule)

    private function journal(Request $r)
    {
        return JournalAudit::with('user')
            ->when($r->filled('du'), fn ($q) => $q->whereDate('created_at', '>=', $r->date('du')))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('created_at', '<=', $r->date('au')))
            ->when($r->filled('utilisateur'), fn ($q) => $q->where('user_id', $r->query('utilisateur')))
            ->when($r->filled('action'), fn ($q) => $q->where('action', $r->query('action')))
            ->when($r->filled('objet'), fn ($q) => $q->where('objet_type', $r->query('objet')));
    }

    public function audit(Request $r)
    {
        $this->authorize('audit.consulter');
        $liste = fn (string $col) => JournalAudit::query()->whereNotNull($col)->distinct()->orderBy($col)->pluck($col, $col)->all();

        return $this->liste($r, 'administration.audit', 'administration.audit-liste', [
            'lignes' => Liste::paginer($this->journal($r), $r, ['date' => 'created_at', 'action' => 'action'], 'created_at'),
            'utilisateurs' => User::orderBy('name')->pluck('name', 'id')->all(), 'actions' => $liste('action'), 'objets' => $liste('objet_type'),
        ]);
    }

    public function exporterAudit(Request $r, ExportService $export)
    {
        $this->authorize('audit.consulter');
        $lignes = $this->journal($r)->orderByDesc('id')->limit(20000)->get()->map(fn ($j) => [Format::dateHeure($j->created_at), $j->user?->name, $j->poste_code,
            $j->action, $j->objet_type, $j->objet_id, $j->avant ? json_encode($j->avant, JSON_UNESCAPED_UNICODE) : '', $j->apres ? json_encode($j->apres, JSON_UNESCAPED_UNICODE) : '']);

        return $export->telecharger('Journal d’audit', ['Date', 'Utilisateur', 'Poste', 'Action', 'Objet', 'Identifiant', 'Avant', 'Après'], $lignes);
    }

    // --- Sauvegardes et état du système

    public function systeme(SauvegardeService $sauvegardes, ArchiveService $archive)
    {
        $this->authorize('admin.gerer');
        $erreur = null;
        $liste = [];
        try {
            $liste = $sauvegardes->liste();
        } catch (\Throwable $e) {
            report($e);
            $erreur = 'Le dossier d’archive est inaccessible.';
        }

        return view('administration.systeme', [
            'sauvegardes' => $liste, 'erreur' => $erreur, 'libre' => (int) disk_free_space(storage_path()), 'total' => (int) disk_total_space(storage_path()),
            'taches' => ['Boîte de dépôt' => Parametre::valeur('tache.depot'), 'Relance de l’archivage' => Parametre::valeur('tache.archivage'),
                'Rapprochement' => Parametre::valeur('tache.rapprochement'), 'Sauvegarde' => Parametre::valeur('tache.sauvegarde'),
                'Surveillance des dossiers' => Parametre::valeur('tache.surveillance')],
            'attente' => collect([Transport::class, AutorisationCoupe::class])->sum(fn ($c) => $c::emis()->whereNull('chemin_archive')->where('source', 'application')->count()),
            'echecs' => DB::table('failed_jobs')->count(), 'test' => json_decode((string) Parametre::valeur('tache.test_restauration'), true),
        ]);
    }

    public function sauvegarder(SauvegardeService $sauvegardes)
    {
        $this->authorize('admin.gerer');

        return $this->ok('Sauvegarde créée : '.basename($sauvegardes->lancer()));
    }

    public function telecharger(string $nom, SauvegardeService $sauvegardes, ArchiveService $archive)
    {
        $this->authorize('admin.gerer');
        $fichier = collect($sauvegardes->liste())->firstWhere('nom', $nom) ?? abort(404);
        AuditService::noter('telechargement_sauvegarde', null, null, ['nom' => $nom]);

        return $archive->disque()->download($fichier['chemin']);
    }

    public function relancer()
    {
        $this->authorize('admin.gerer');
        Artisan::call('drf:archiver');

        return $this->ok(trim(Artisan::output()));
    }

    public function testRestauration(Request $r)
    {
        $this->authorize('admin.gerer');
        $data = $r->validate(['date' => ['required', 'date', 'before_or_equal:today'], 'resultat' => ['required', 'string', 'max:500']]);
        Parametre::definir('tache.test_restauration', json_encode($data + ['par' => $r->user()->name], JSON_UNESCAPED_UNICODE), 'taches');
        AuditService::noter('test_restauration', null, null, $data);

        return $this->ok('Test de restauration consigné.');
    }
}
