<?php

namespace App\Http\Controllers;

use App\Models\{DocumentEntrant, FichierArchive};
use App\Services\ArchiveService;

/** Accès contrôlé aux fichiers du disque d'archive : jamais exposés directement. */
class FichierController extends Controller
{
    public function __construct(private ArchiveService $archive) {}

    private function autoriser($objet): void
    {
        abort_unless($objet && auth()->user()->can('consulter'), 403);
        if ($objet instanceof DocumentEntrant) {
            abort_unless(auth()->user()->can('depot.traiter') || $objet->objet, 403);
            return;
        }
        $source = $objet instanceof \App\Models\Quittance ? $objet->source : $objet;
        $type = $source->type_transport_id ?? $source->type_autorisation_id ?? null;
        abort_if($type && ! auth()->user()->peutVoirType($type), 403);
    }

    public function voir(FichierArchive $fichier)
    {
        $this->autoriser($fichier->objet);
        $disque = $this->archive->disque();
        abort_unless($disque->exists($fichier->chemin), 404, 'Fichier absent de l’archive.');
        $ext = strtolower(pathinfo($fichier->chemin, PATHINFO_EXTENSION));
        $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'json' => 'application/json'];
        $disposition = isset($types[$ext]) && ! request()->boolean('telecharger') ? 'inline' : 'attachment';

        return response($disque->get($fichier->chemin), 200, [
            'Content-Type' => $types[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => $disposition.'; filename="'.basename($fichier->chemin).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
