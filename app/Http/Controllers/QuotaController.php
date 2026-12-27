<?php

namespace App\Http\Controllers;

use App\Models\AutorisationSource;
use App\Repositories\{ReferentielRepository, SourceRepository};
use App\Services\{ExportService, QuotaService};
use App\Support\Format;
use Illuminate\Http\Request;

class QuotaController extends Controller
{
    public function __construct(private SourceRepository $repo, private QuotaService $quota, private ReferentielRepository $refs) {}

    public function index(Request $r)
    {
        $this->authorize('viewAny', AutorisationSource::class);
        $lignes = $this->repo->ouvertes($r, $r->user())->orderByDesc('date_autorisation')->paginate(10)->withQueryString();

        return $this->liste($r, 'quotas.index', 'quotas.liste', [
            'lignes' => $lignes,
            'situations' => $lignes->getCollection()->mapWithKeys(fn ($s) => [$s->id => $this->quota->situation($s)]),
            'seuil' => (float) \App\Models\Parametre::valeur('seuil_alerte_quota', 10),
            'mode' => \App\Models\Parametre::valeur('seuil_alerte_mode', 'pourcentage'),
            'types' => $this->refs->types('transport', $r->user()->idsTypesAutorises()), 'operateurs' => $this->refs->operateurs(),
        ]);
    }

    /** Relevé de quota en PDF ou Excel. */
    public function releve(Request $r, AutorisationSource $source, ExportService $export)
    {
        $this->authorize('view', $source);
        $lignes = $this->quota->situation($source)->map(fn ($s) => ['Solde', $s['produit']->libelle_court, $s['total'], $s['deja'], $s['restant']])->values();
        foreach ($source->transports()->engagentQuota()->with('lignes.produit')->orderBy('valide_le')->get() as $t) {
            foreach ($t->lignes->where('quantite', '>', 0) as $l) {
                $lignes->push([$t->numero_complet.' du '.Format::date($t->date_signature), $l->produit->libelle_court, '', (int) $l->quantite, '']);
            }
        }

        return $export->telecharger('Relevé de quota '.$source->reference, ['Transport', 'Produit', 'Autorisé', 'Transporté', 'Restant'],
            $lignes, $r->query('format') === 'pdf' ? 'pdf' : 'xlsx');
    }
}
