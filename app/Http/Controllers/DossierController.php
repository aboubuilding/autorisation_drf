<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, Parametre, Transport};
use App\Repositories\DossierRepository;
use App\Services\{ArchiveService, DossierService, QuotaService};
use App\Services\Document\DocumentService;
use Illuminate\Http\Request;

/** Actions communes aux deux familles : circuit, aperçu, impression, annulation. */
class DossierController extends Controller
{
    public function __construct(private DossierService $service, private DossierRepository $repo, private ArchiveService $archive,
        private DocumentService $documents) {}

    private function dossier(string $famille, int $id, string $droit): Transport|AutorisationCoupe
    {
        $d = $this->repo->modele($famille)::with('type')->findOrFail($id);
        $this->authorize($droit, $d);

        return $d;
    }

    private function fiche(Transport|AutorisationCoupe $d): string
    {
        return route($d->famille() === 'transport' ? 'transports.show' : 'coupes.show', $d);
    }

    public function soumettre(string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'soumettre');
        $this->service->soumettre($d);

        return $this->ok('Dossier soumis à vérification.', [], $this->fiche($d));
    }

    public function verifier(Request $r, string $famille, int $id)
    {
        $this->service->verifier($this->dossier($famille, $id, 'verifier'), $r->input('motif'));

        return $this->ok('Dossier marqué vérifié.');
    }

    public function renvoyer(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'verifier');
        $r->validate(['motif' => ['required', 'string', 'max:500']]);
        $this->service->renvoyer($d, $r->input('motif'));

        return $this->ok('Dossier renvoyé en brouillon.', [], route('validation.index'));
    }

    public function valider(string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'valider');
        $this->service->valider($d, auth()->user());

        return $this->ok("Autorisation {$d->numero_complet} validée.", [], $this->fiche($d));
    }

    public function annuler(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'annuler');
        $r->validate(['motif' => ['required', 'string', 'max:500']]);
        $this->service->annuler($d, auth()->user(), $r->input('motif'));

        return $this->ok("Autorisation {$d->numero_complet} annulée.");
    }

    public function supprimer(string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'delete');
        $this->service->supprimerBrouillon($d);

        return $this->ok('Brouillon abandonné.', [], route($famille === 'transport' ? 'transports.index' : 'coupes.index'));
    }

    /** Comptage et trace de chaque impression (RG11). */
    public function imprimer(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'imprimer');
        $mode = $r->input('mode') === 'preimprime' ? 'preimprime' : 'complet';
        $this->service->imprimer($d, $mode);

        return $this->ok('Impression enregistrée.', ['url' => route('dossiers.pdf', [$famille, $id])
            .($mode === 'preimprime' ? '?mode=preimprime&imprimante='.urlencode($r->input('imprimante', 'defaut')) : ''),
            'impressions' => $d->nb_impressions]);
    }

    public function pdf(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'view');
        if ($r->query('mode') === 'preimprime') {
            $this->authorize('imprimer', $d);
            $pdf = $this->documents->preimprime($d, (string) $r->query('imprimante', 'defaut'));
        } else {
            // Émis : la copie figée à la validation ; sinon aperçu régénéré
            $pdf = $d->numero_seq && $d->statut->value !== 'annule' || $d->sha256_pdf
                ? $this->archive->pdfContenu($d) : $this->documents->pdf($d);
        }
        $nom = ($d->numero_seq ? $this->archive->nomBase($d) : 'brouillon-'.$d->id).'.pdf';

        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => ($r->boolean('telecharger') ? 'attachment' : 'inline')."; filename=\"$nom\""]);
    }

    public function word(string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'imprimer');

        return response($this->documents->docx($d), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$this->archive->nomBase($d).'.docx"']);
    }

    public function archiver(string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'view');
        abort_unless(auth()->user()->canAny(['dossier.imprimer', 'archives.relancer']), 403);
        if (! $d->numero_seq) {
            throw new RegleMetier('Seule une autorisation numérotée est archivée.');
        }
        if (! $this->archive->archiverSansEchec($d)) {
            throw new RegleMetier('L’archive est indisponible : un nouvel essai est programmé.');
        }

        return $this->ok('Archivage effectué.');
    }

    /** Décalage horizontal et vertical par imprimante (papier pré-imprimé). */
    public function decalage(Request $r)
    {
        abort_unless($r->user()->canAny(['dossier.imprimer', 'referentiels.gerer']), 403);
        $data = $r->validate(['imprimante' => ['required', 'alpha_dash', 'max:40'], 'x' => ['required', 'numeric', 'between:-50,50'], 'y' => ['required', 'numeric', 'between:-50,50']]);
        Parametre::definir("decalage.{$data['imprimante']}", json_encode(['x' => (float) $data['x'], 'y' => (float) $data['y']]), 'impression');

        return $this->ok('Décalage enregistré.');
    }

    public function validationIndex(Request $r, QuotaService $quota)
    {
        abort_unless($r->user()->can('dossier.verifier'), 403);
        $file = $this->repo->fileValidation($r->user(), $r->query('famille'));
        $d = $r->filled('dossier')
            ? $file->first(fn ($x) => $x->famille().'-'.$x->id === $r->query('dossier'))
            : $file->first();
        $details = [];
        if ($d) {
            $details = ['erreurs' => $this->service->regles($d)->erreurs($d), 'historique' => $this->service->historique($d),
                'cumuls' => $d instanceof Transport ? $quota->cumuls($d) : null, 'avertissements' => $this->avertissements($d, $quota)];
        }

        return view('dossiers.validation', ['file' => $file, 'd' => $d] + $details);
    }

    private function avertissements(Transport|AutorisationCoupe $d, QuotaService $quota): array
    {
        $a = [];
        if (! $d->beneficiairePrincipal()?->telephone) {
            $a[] = 'Le bénéficiaire n’a pas de numéro de téléphone.';
        }
        if ($d instanceof Transport && $d->dossierSource) {
            foreach ($quota->cumuls($d) as $c) {
                if ($c['quantite'] > 0 && $c['restant'] >= 0 && $c['restant'] <= $c['total'] * (float) Parametre::valeur('seuil_alerte_quota', 10) / 100) {
                    $a[] = "Après ce transport, il restera {$c['restant']} {$c['produit']->libelle_court}.";
                }
            }
        }

        return $a;
    }

    public function annulations(Request $r)
    {
        abort_unless($r->user()->can('consulter'), 403);
        $liste = collect();
        foreach (['transport' => Transport::class, 'coupe' => AutorisationCoupe::class] as $f => $classe) {
            if ($r->filled('famille') && $r->query('famille') !== $f) {
                continue;
            }
            $liste = $liste->concat($classe::dansPortee($r->user())->where('statut', 'annule')
                ->with($f === 'transport' ? ['type', 'annulateur', 'lignes.produit'] : ['type', 'annulateur'])->get());
        }
        $page = max(1, (int) $r->query('page', 1));
        $lignes = new \Illuminate\Pagination\LengthAwarePaginator($liste->sortByDesc('annule_le')->forPage($page, 20)->values(),
            $liste->count(), 20, $page, ['path' => $r->url(), 'query' => $r->query()]);

        return $this->liste($r, 'dossiers.annulations', 'dossiers.annulations-liste', ['lignes' => $lignes]);
    }

    public function impressions(Request $r)
    {
        abort_unless($r->user()->can('dossier.imprimer'), 403);
        $famille = $r->query('famille') === 'coupe' ? 'coupe' : 'transport';
        $lignes = $this->repo->modele($famille)::dansPortee($r->user())->emis()->with('type')
            ->when($r->filled('numero'), fn ($q) => $q->where('numero_complet', 'like', \App\Support\Liste::motif($r->query('numero'))))
            ->orderByDesc('valide_le')->paginate(20)->withQueryString();

        return $this->liste($r, 'dossiers.impressions', 'dossiers.impressions-liste', ['lignes' => $lignes]);
    }
}
