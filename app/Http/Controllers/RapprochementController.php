<?php

namespace App\Http\Controllers;

use App\Enums\TypeAnomalie;
use App\Models\{AnomalieRapprochement, Parametre};
use App\Services\{ExportService, RapprochementService};
use App\Support\{Format, Liste};
use Illuminate\Http\Request;

class RapprochementController extends Controller
{
    public function __construct(private RapprochementService $service) {}

    private function requete(Request $r)
    {
        return AnomalieRapprochement::with('transport', 'resoluePar')
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->query('type')))
            ->when($r->query('etat', 'ouvertes') === 'ouvertes', fn ($q) => $q->whereNull('resolue_le'))
            ->when($r->query('etat') === 'resolues', fn ($q) => $q->whereNotNull('resolue_le'));
    }

    public function index(Request $r)
    {
        $this->authorize('rapprochement.consulter');

        return $this->liste($r, 'rapprochement.index', 'rapprochement.liste', [
            'lignes' => Liste::paginer($this->requete($r), $r, ['type' => 'type', 'date' => 'detectee_le'], 'detectee_le'),
            'dernier' => Parametre::valeur('tache.rapprochement'),
        ]);
    }

    public function lancer()
    {
        $this->authorize('rapprochement.lancer');
        $n = $this->service->executer();

        return $this->ok("Rapprochement terminé : $n anomalie(s) ouverte(s).");
    }

    public function resoudre(Request $r, AnomalieRapprochement $anomalie)
    {
        $this->authorize('rapprochement.lancer');
        $data = $r->validate(['action' => ['required', 'in:regenerer_pdf,recreer_json,restaure,ignorer'], 'commentaire' => ['required', 'string', 'max:500']]);
        $this->service->resoudre($anomalie, $data['action'], $data['commentaire'], $r->user());

        return $this->ok('Anomalie traitée.');
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('rapprochement.consulter');
        $lignes = $this->requete($r)->orderByDesc('detectee_le')->get()->map(fn ($a) => [$a->type->libelle(), $a->transport?->numero_complet,
            $a->chemin, Format::dateHeure($a->detectee_le), $a->resolue_le ? 'Résolue' : 'Ouverte', $a->commentaire]);

        return $export->telecharger('Anomalies de rapprochement', ['Type', 'Enregistrement', 'Chemin', 'Détectée le', 'Statut', 'Commentaire'], $lignes);
    }
}
