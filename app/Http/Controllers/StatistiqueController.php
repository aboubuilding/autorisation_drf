<?php

namespace App\Http\Controllers;

use App\Models\{ExecutionConsolidation, JournalAudit, Parametre, TypeAutorisation};
use App\Repositories\ReferentielRepository;
use App\Services\{ArchiveService, AuditService, ConsolidationService, ExportService, StatistiqueService, SuiviPeriodeService};
use App\Support\Format;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class StatistiqueController extends Controller
{
    private const FILTRES = ['du', 'au', 'du2', 'au2', 'type', 'operateur', 'produit', 'source', 'region'];

    public function __construct(private StatistiqueService $stats, private ReferentielRepository $refs, private ExportService $export) {}

    private function filtres(Request $r): array
    {
        $r->validate(['du' => ['nullable', 'date'], 'au' => ['nullable', 'date'], 'du2' => ['nullable', 'date'], 'au2' => ['nullable', 'date']]);

        return array_filter($r->only(self::FILTRES), 'filled');
    }

    private function listes(Request $r): array
    {
        return ['types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()), 'optionsOperateurs' => $this->refs->operateurs(), 'optionsProduits' => $this->refs->produits()];
    }

    public function tableau(Request $r, SuiviPeriodeService $suivi)
    {
        $this->authorize('stats.perimetre');
        $r->validate(['periode' => ['nullable', 'in:'.implode(',', array_keys(SuiviPeriodeService::PERIODES))]]);
        $user = $r->user();
        $f = $suivi->periode($this->filtres($r) + array_filter($r->only('periode'), 'filled'));
        $operations = $suivi->operations($user, $f);
        $parametres = array_filter($r->only(['periode', ...self::FILTRES]), 'filled');

        return $this->liste($r, 'statistiques.tableau', 'statistiques.tableau-contenu', $this->stats->tableau($user, $f) + [
            'filtres' => $f, 'evolution' => $suivi->evolution($user, $f), 'precedent' => $suivi->precedent($user, $f),
            'activite' => $suivi->activite($operations, $user, $f),
            'journal' => $suivi->journal($operations, max(1, $r->integer('page')), route('statistiques.tableau'), $parametres),
            'types' => $this->refs->types(null, $user->idsTypesAutorises()),
        ] + $this->listes($r));
    }

    public function rapports(Request $r)
    {
        $this->authorize('rapports.voir');
        $code = $r->query('rapport', 'volumes_produit');
        abort_unless(isset(StatistiqueService::RAPPORTS[$code]), 404);
        [$entetes, $lignes] = $this->stats->rapport($code, $r->user(), $this->filtres($r));

        return view('statistiques.rapports', compact('code', 'entetes', 'lignes') + ['jeux' => $this->jeux($r)] + $this->listes($r));
    }

    public function exporterRapport(Request $r, string $format)
    {
        $this->authorize('rapports.voir');
        $code = $r->query('rapport', 'volumes_produit');
        abort_unless(isset(StatistiqueService::RAPPORTS[$code]), 404);
        [$entetes, $lignes] = $this->stats->rapport($code, $r->user(), $this->filtres($r));

        return $this->export->telecharger(StatistiqueService::RAPPORTS[$code], $entetes, $lignes, $format);
    }

    private function jeux(Request $r): array
    {
        return json_decode((string) Parametre::valeur('filtres_'.$r->user()->id), true) ?: [];
    }

    /** Enregistre un jeu de filtres propre à l'utilisateur. */
    public function enregistrerFiltres(Request $r)
    {
        $this->authorize('rapports.voir');
        $data = $r->validate(['nom' => ['required', 'string', 'max:60'], 'requete' => ['required', 'string', 'max:1000']], [], ['nom' => 'nom du jeu']);
        parse_str(ltrim($data['requete'], '?'), $q);
        $jeux = $this->jeux($r);
        $jeux[$data['nom']] = array_intersect_key($q, array_flip(['rapport', ...self::FILTRES]));
        Parametre::definir('filtres_'.$r->user()->id, json_encode($jeux), 'filtres');

        return $this->ok('Jeu de filtres enregistré.');
    }

    public function alertes(Request $r)
    {
        $this->authorize('alertes.voir');
        $lignes = $this->stats->alertes($r->user()->idsTypesAutorises());
        if ($r->query('export')) {
            return $this->export->telecharger('Alertes de quota', ['Importation', 'Opérateur', 'Produit', 'Autorisé', 'Transporté', 'Restant', 'Statut'],
                $lignes->map(fn ($l) => [$l->reference, $l->raison_sociale, $l->libelle_court, (int) $l->quantite_autorisee, (int) $l->quantite_transportee, (int) $l->restant, $l->statut]));
        }

        return view('statistiques.alertes', ['lignes' => $lignes]);
    }

    public function registre(Request $r)
    {
        $this->authorize('registre.voir');
        $types = TypeAutorisation::when($r->user()->idsTypesAutorises() !== null, fn ($q) => $q->whereIn('id', $r->user()->idsTypesAutorises()))->orderBy('libelle')->get();
        $type = $types->firstWhere('id', (int) $r->query('type')) ?? $types->first();
        $annee = (int) $r->query('annee', now()->year);
        $lignes = $type ? $this->stats->registre($type, $annee) : collect();
        $entetes = ['Numéro', 'Date', 'Opérateur / bénéficiaire', 'Produits', 'Statut'];
        $format = $r->query('format');
        if ($type && in_array($format, ['xlsx', 'csv'])) {
            return $this->export->telecharger("Registre {$type->code} $annee", $entetes, $lignes, $format);
        }
        if ($type && $format === 'pdf') {
            AuditService::noter('export', null, null, ['titre' => "Registre {$type->code} $annee", 'format' => 'pdf']);

            return Pdf::loadView('exports.table', ['titre' => "Registre — {$type->libelle} — $annee", 'entetes' => $entetes, 'lignes' => $lignes])
                ->setPaper('a4', 'landscape')->stream('registre.pdf');
        }

        return view('statistiques.registre', compact('types', 'type', 'annee', 'lignes', 'entetes') + [
            'recents' => JournalAudit::with('user')->where('action', 'export')->orderByDesc('id')->limit(10)->get()]);
    }

    /** JSON consolidés du type et de l'année, dans une archive zip. */
    public function json(Request $r, ArchiveService $archive)
    {
        $this->authorize('registre.voir');
        $type = TypeAutorisation::findOrFail($r->integer('type'));
        abort_unless($r->user()->peutVoirType($type->id), 403);
        $annee = $r->integer('annee') ?: now()->year;
        $fichiers = collect($archive->disque()->allFiles("{$type->code}"))->filter(fn ($f) => str_ends_with($f, '.json') && str_contains($f, "/$annee/"));
        abort_if($fichiers->isEmpty(), 404, 'Aucun fichier JSON pour cette sélection.');
        $zip = new \ZipArchive;
        $chemin = tempnam(sys_get_temp_dir(), 'drf');
        $zip->open($chemin, \ZipArchive::OVERWRITE);
        foreach ($fichiers as $f) {
            $zip->addFromString($f, $archive->disque()->get($f));
        }
        $zip->close();
        AuditService::noter('export', null, null, ['titre' => "JSON {$type->code} $annee", 'format' => 'zip']);

        return response()->download($chemin, "json-{$type->code}-$annee.zip")->deleteFileAfterSend();
    }

    public function consolidation(Request $r, ConsolidationService $service)
    {
        $this->authorize('consolidation.gerer');

        return view('statistiques.consolidation', ['dossiers' => $service->dossiers(),
            'executions' => ExecutionConsolidation::orderByDesc('id')->paginate(15), 'planifiee' => (bool) Parametre::valeur('consolidation_planifiee')]);
    }

    public function ajouterDossier(Request $r, ConsolidationService $service)
    {
        $this->authorize('consolidation.gerer');
        $data = $r->validate(['chemin' => ['required', 'string', 'max:500'], 'poste' => ['nullable', 'string', 'max:40']]);
        $service->ajouterDossier($data['chemin'], $data['poste'] ?? null);

        return $this->ok('Dossier ajouté.');
    }

    public function planifier()
    {
        $this->authorize('consolidation.gerer');
        $actif = ! Parametre::valeur('consolidation_planifiee');
        Parametre::definir('consolidation_planifiee', $actif ? '1' : '0', 'consolidation');

        return $this->ok($actif ? 'Consolidation quotidienne planifiée.' : 'Planification désactivée.');
    }

    public function consolider(Request $r, ConsolidationService $service)
    {
        $this->authorize('consolidation.gerer');
        if ($r->filled('execution')) {
            $e = ExecutionConsolidation::findOrFail($r->integer('execution'));
            $resultat = $service->executer($e->dossier, $e->poste_code, collect($e->erreurs)->pluck('fichier')->all());
        } else {
            $dossier = collect($service->dossiers())->get($r->integer('dossier')) ?? abort(404);
            $resultat = $service->executer($dossier['chemin'], $dossier['poste']);
        }

        return $this->ok("Lus : {$resultat->fichiers_lus}, importés : {$resultat->importes}, ignorés : {$resultat->ignores}, erreurs : ".count($resultat->erreurs ?? []).'.');
    }
}
