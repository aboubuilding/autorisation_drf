<?php

namespace App\Http\Controllers;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, Parametre, Transport};
use App\Repositories\DossierRepository;
use App\Services\{ApercuDocument, ArchiveService, DossierService, QuotaService};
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

    public function etablir(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'etablir');
        $valider = $r->boolean('valider');
        abort_if($valider && ! $r->user()->can('dossier.decider'), 403);
        $this->service->etablir($d, $r->user());
        if ($valider) {
            $this->service->decider($d->refresh(), true);

            return $this->ok("Autorisation {$d->libelle_numero} enregistrée et validée.", [], $this->fiche($d));
        }

        return $this->ok("Autorisation {$d->libelle_numero} établie.", [], $this->fiche($d).'?imprimer=1');
    }

    public function decider(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'decider');
        $r->validate(['valide' => ['required', 'boolean']]);
        $this->service->decider($d, $r->boolean('valide'));

        return $this->ok($r->boolean('valide') ? "Dossier {$d->libelle_numero} validé : il est compté dans les statistiques."
            : "Dossier {$d->libelle_numero} non validé : il n’est pas compté.");
    }

    public function numeroter(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'numeroter');
        $r->validate(['numero' => ['required', 'integer', 'min:1', 'max:999999']]);
        $this->service->renseignerNumero($d, (int) $r->input('numero'));

        return $this->ok("Numéro {$d->refresh()->numero_complet} enregistré.");
    }

    public function invalider(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'invalider');
        $r->validate(['motif' => ['required', 'string', 'max:1000']]);
        app(\App\Services\InvalidationService::class)->invalider($d, $r->input('motif'), $r->user());

        return $this->ok("Document {$d->libelle_numero} invalidé : il n’est plus compté dans les statistiques.");
    }

    public function retablir(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'retablir');
        $r->validate(['motif' => ['nullable', 'string', 'max:1000']]);
        app(\App\Services\InvalidationService::class)->retablir($d, $r->input('motif'), $r->user());

        return $this->ok("Document {$d->libelle_numero} rétabli : il est de nouveau compté.");
    }

    public function annuler(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'annuler');
        $r->validate(['motif' => ['required', 'string', 'max:500']]);
        $this->service->annuler($d, auth()->user(), $r->input('motif'));

        return $this->ok("Autorisation {$d->libelle_numero} annulée.");
    }

    public function supprimer(Request $r, string $famille, int $id)
    {
        $d = $this->dossier($famille, $id, 'delete');
        $brouillon = $d->statut === \App\Enums\StatutDossier::Brouillon;
        $r->validate(['motif' => [$brouillon ? 'nullable' : 'required', 'string', 'max:500']]);
        $this->service->supprimer($d, $r->input('motif'));

        return $this->ok($brouillon ? 'Brouillon abandonné.' : "Autorisation {$d->libelle_numero} supprimée : les quantités sont remises en stock.",
            [], route($famille === 'transport' ? 'transports.index' : 'coupes.index'));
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
        // Un document repris garde son fichier d'origine (Word) : on le remet tel quel, sans rédiger un autre texte
        if ($d->documentOrigine()) {
            $extension = preg_replace('/\W/', '', pathinfo($d->chemin_archive, PATHINFO_EXTENSION));

            return response($this->archive->disque()->get($d->chemin_archive), 200, ['Content-Type' => 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="'.$this->archive->nomBase($d).'.'.$extension.'"']);
        }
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

    /** Aperçu dans la page du document Word d'origine d'un acte repris. */
    public function apercu(string $famille, int $id, ApercuDocument $apercu)
    {
        $d = $this->dossier($famille, $id, 'view');
        abort_unless($d->documentOrigine() && ApercuDocument::prevoit(pathinfo($d->chemin_archive, PATHINFO_EXTENSION)), 404);

        return $apercu->reponse($this->archive->disque()->get($d->chemin_archive), pathinfo($d->chemin_archive, PATHINFO_EXTENSION), $d->libelle_numero);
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
