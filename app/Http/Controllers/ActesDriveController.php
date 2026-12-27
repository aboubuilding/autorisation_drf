<?php

namespace App\Http\Controllers;

use App\Services\{ActesDriveService, ApercuDocument, ArchiveService};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/** Écran « Actes sur le Drive » : consultation de tous les documents, repris ou non. */
class ActesDriveController extends Controller
{
    public function __construct(private ActesDriveService $actes, private ArchiveService $archive) {}

    public function index(Request $r)
    {
        $this->authorize('consulter');
        $erreur = null;
        try {
            $toutes = $this->actes->lignes($r->user(), $r->boolean('actualiser'));
        } catch (\Throwable $e) {
            report($e);
            [$toutes, $erreur] = [collect(), 'Le Drive est inaccessible : vérifiez qu’il est ouvert sur ce poste.'];
        }
        $cherche = Str::lower(trim((string) $r->query('recherche')));
        $lignes = $toutes
            ->when($r->filled('dossier'), fn ($c) => $c->where('dossier', $r->query('dossier')))
            ->when($r->filled('statut'), fn ($c) => $c->where('statut', $r->query('statut')))
            ->when($cherche !== '', fn ($c) => $c->filter(fn ($l) => str_contains(Str::lower($l['nom'].' '.$l['acte']?->numero_complet.' '
                .$l['acte']?->beneficiairePrincipal()?->raison_sociale.' '.$l['acte']?->type->libelle), $cherche)));
        $page = max(1, (int) $r->query('page', 1));

        return $this->liste($r, 'actes-drive.index', 'actes-drive.liste', [
            'lignes' => new LengthAwarePaginator($lignes->forPage($page, 25)->values(), $lignes->count(), 25, $page, ['path' => $r->url(), 'query' => $r->query()]),
            'compteurs' => $toutes->countBy('statut'), 'total' => $toutes->count(), 'erreur' => $erreur,
            'dossiers' => $toutes->pluck('dossier', 'dossier')->all(),
        ]);
    }

    /** Remet le fichier tel quel. Seuls les chemins de la liste visible sont servis. */
    public function fichier(Request $r)
    {
        $this->authorize('consulter');
        $ligne = $this->actes->lignes($r->user())->firstWhere('chemin', (string) $r->query('chemin'));
        abort_unless($ligne, 404);

        return response($this->archive->disque()->get($ligne['chemin']), 200, ['Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.Str::ascii(str_replace(['"', '\\'], '', $ligne['nom'])).'"']);
    }

    /** Aperçu dans la page d'un acte du Drive (mêmes droits que son téléchargement). */
    public function apercu(Request $r, ApercuDocument $apercu)
    {
        $this->authorize('consulter');
        $ligne = $this->actes->lignes($r->user())->firstWhere('chemin', (string) $r->query('chemin'));
        abort_unless($ligne && ApercuDocument::prevoit(pathinfo($ligne['chemin'], PATHINFO_EXTENSION)), 404);

        return $apercu->reponse($this->archive->disque()->get($ligne['chemin']), pathinfo($ligne['chemin'], PATHINFO_EXTENSION), $ligne['nom']);
    }
}
