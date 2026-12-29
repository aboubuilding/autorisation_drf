<?php

namespace App\Http\Controllers;

use App\Jobs\LireTransportsHistoriques;
use App\Models\{FichierTransportHistorique, Parametre, TransportHistorique};
use App\Services\{ApercuDocument, ExportService};
use App\Services\TransportsHistoriques\{ExtracteurTransport, TransportsHistoriquesService};
use App\Support\{Format, Liste};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Anciennes autorisations de transport lues dans le dossier « DRF TRANSPORT » : statistiques, liste et fiches. */
class TransportsHistoriquesController extends Controller
{
    private const FILTRES = ['annee', 'categorie', 'region', 'regime', 'famille', 'statut', 'recherche'];

    public function __construct(private TransportsHistoriquesService $service) {}

    /** Actes filtrés ; par défaut, les actes retenus et valides (ni doublons, ni incomplets, ni invalidés). */
    private function requete(Request $r): Builder
    {
        $f = array_filter($r->only(self::FILTRES), 'filled');

        return TransportHistorique::query()
            ->when(in_array($f['statut'] ?? 'retenu', ['retenu', 'invalide'], true),
                fn ($q) => $q->where('transports_historiques.statut', 'retenu')->where('valide', ($f['statut'] ?? 'retenu') === 'retenu'),
                fn ($q) => $q->where('transports_historiques.statut', $f['statut']))
            ->when(isset($f['annee']), fn ($q) => $f['annee'] === 'aucune' ? $q->whereNull('annee') : $q->where('annee', (int) $f['annee']))
            ->when(isset($f['categorie']), fn ($q) => $q->where('categorie', $f['categorie']))
            ->when(isset($f['region']), fn ($q) => $q->where('region', $f['region']))
            ->when(isset($f['regime']), fn ($q) => $q->where('regime', $f['regime']))
            ->when(isset($f['famille']), fn ($q) => $q->whereHas('lignes', fn ($l) => $l->where('famille', $f['famille'])))
            ->when(isset($f['recherche']), fn ($q) => $q->where(fn ($w) => $w->where('beneficiaire', 'like', Liste::motif($f['recherche']))
                ->orWhere('localite', 'like', Liste::motif($f['recherche']))->orWhere('prefecture', 'like', Liste::motif($f['recherche']))));
    }

    public function index(Request $r)
    {
        $this->authorize('reprise.rapport');
        $base = $this->requete($r);
        $actes = $base->clone()->with('fichier')->withCount('lignes');
        $ids = $base->clone()->select('transports_historiques.id');
        $compter = fn (string $colonne) => $base->clone()->selectRaw("$colonne as cle, COUNT(*) as n")->groupBy($colonne)->orderByDesc('n')->pluck('n', 'cle');
        // Jointure et COUNT(*) (lignes de produit) : le COUNT(DISTINCT) sur 150 000 lignes coûtait plus d'une seconde
        $familles = DB::table('produits_transport_historique as pth')->joinSub($ids, 'th', 'th.id', '=', 'pth.transport_historique_id')
            ->selectRaw('pth.famille, SUM(pth.quantite) as quantite, COUNT(*) as actes')->groupBy('pth.famille')->orderByDesc('quantite')->get();

        return $this->liste($r, 'transports-historiques.index', 'transports-historiques.contenu', [
            'actes' => Liste::paginer($actes, $r, ['annee' => 'annee', 'beneficiaire' => 'beneficiaire', 'region' => 'region'], 'annee', 'desc', 25),
            'total' => $base->clone()->count(),
            'produits' => (int) $base->clone()->sum('nb_produits'),
            'beneficiaires' => $base->clone()->distinct()->count('beneficiaire'),
            'parAnnee' => $compter('annee')->sortKeys(),
            'parCategorie' => $compter('categorie'), 'parRegion' => $compter('region'), 'parRegime' => $compter('regime'),
            'parSource' => $compter('annee_source'), 'familles' => $familles,
            'principaux' => $base->clone()->whereNotNull('beneficiaire')->selectRaw('beneficiaire as cle, COUNT(*) as n, SUM(nb_produits) as produits')
                ->groupBy('beneficiaire')->orderByDesc('n')->limit(10)->get(),
            'etat' => $this->etat(),
            'options' => $this->options(),
        ]);
    }

    /** Avancement de la lecture du dossier. */
    private function etat(): array
    {
        return [
            'racine' => $this->service->racine(),
            'fichiers' => FichierTransportHistorique::selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut'),
            'copies' => (int) FichierTransportHistorique::sum('nb_copies'),
            'ranges' => FichierTransportHistorique::whereNotNull('chemin_classe')->count(),
            'actes' => TransportHistorique::selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut'),
            'derniere' => Parametre::valeur('tache.transports_historiques'),
        ];
    }

    private function options(): array
    {
        $distincts = fn (string $c) => TransportHistorique::whereNotNull($c)->distinct()->orderBy($c)->pluck($c, $c)->all();

        return [
            'annees' => ['aucune' => 'Sans année'] + collect($distincts('annee'))->sortKeysDesc()->all(),
            'regions' => $distincts('region'),
            'familles' => self::familles(),
        ];
    }

    public static function familles(): array
    {
        return collect(ExtracteurTransport::FAMILLES)->except(['tronc', 'fagot', 'stere'])->all() + ['m3' => 'Volume (m³)', 'autre' => 'Autres produits'];
    }

    public function show(TransportHistorique $acte)
    {
        $this->authorize('reprise.rapport');
        $acte->load('fichier.chemins', 'lignes', 'original.fichier');

        return view('transports-historiques.show', ['acte' => $acte, 'autres' => $acte->fichier->actes()->where('id', '!=', $acte->id)->get(),
            'copies' => TransportHistorique::where('doublon_de', $acte->id)->with('fichier')->limit(50)->get(),
            'coupes' => app(\App\Services\TransportsHistoriques\CoupeLiee::class)->pour($acte, auth()->user()),
            'importations' => $acte->citees()->where('nature', 'importation')->get()]);
    }

    /** Fichier d'origine, remis tel quel (seuls les fichiers inventoriés sont servis). */
    /** Invalidation motivée d'un ancien transport : conservé, il n'est plus compté. */
    public function invalider(Request $r, TransportHistorique $acte)
    {
        $this->authorize('document.invalider');
        abort_unless($acte->statut === 'retenu', 403);
        $r->validate(['motif' => ['required', 'string', 'max:1000']]);
        app(\App\Services\InvalidationService::class)->invalider($acte, $r->input('motif'), $r->user());

        return $this->ok('Autorisation invalidée : elle n’est plus comptée.');
    }

    public function retablir(Request $r, TransportHistorique $acte)
    {
        $this->authorize('document.invalider');
        $r->validate(['motif' => ['nullable', 'string', 'max:1000']]);
        app(\App\Services\InvalidationService::class)->retablir($acte, $r->input('motif'), $r->user());

        return $this->ok('Autorisation rétablie : elle est de nouveau comptée.');
    }

    public function fichier(FichierTransportHistorique $fichier)
    {
        $this->authorize('reprise.rapport');

        return response($this->service->contenu($fichier), 200, ['Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.Str::ascii(str_replace(['"', '\\'], '', $fichier->nom_fichier)).'"']);
    }

    /** Aperçu dans la page du fichier d'origine. */
    public function apercu(FichierTransportHistorique $fichier, ApercuDocument $apercu)
    {
        $this->authorize('reprise.rapport');
        $extension = pathinfo($fichier->nom_fichier, PATHINFO_EXTENSION);
        abort_unless(ApercuDocument::prevoit($extension), 404);

        return $apercu->reponse($this->service->contenu($fichier), $extension, $fichier->nom_fichier);
    }

    /** Vérification du dossier : nouveaux fichiers inventoriés, lus et rangés en tâche de fond. */
    public function lancer()
    {
        $this->authorize('reprise.lancer');
        $this->service->racine() ?? throw new \App\Exceptions\RegleMetier('Indiquez le dossier DRF TRANSPORT dans Administration, Paramètres (rubrique Drive).');
        $etat = LireTransportsHistoriques::etat();
        if (in_array($etat['etat'], ['en_attente', 'inventaire', 'lecture', 'rangement'], true) && \Illuminate\Support\Carbon::parse($etat['maj'] ?? now())->diffInMinutes(now()) < 60) {
            return $this->ok('Une vérification du Drive est déjà en cours : suivez son avancement dans le bandeau.');
        }
        // L'inventaire du dossier peut prendre plusieurs minutes : tout se fait en tâche de fond, la page n'attend pas
        Parametre::definir(LireTransportsHistoriques::ETAT, json_encode(['etat' => 'en_attente', 'debut' => now()->toDateTimeString(),
            'maj' => now()->toDateTimeString(), 'actes_avant' => TransportHistorique::disponibles()->count()]), 'taches');
        LireTransportsHistoriques::dispatch(true);

        return $this->ok('Vérification du Drive lancée en arrière-plan. Vous pouvez continuer à travailler : le bandeau indique son avancement.');
    }

    /** Avancement de la vérification du Drive (bandeau des autorisations de transport). */
    public function verification()
    {
        abort_unless(auth()->user()->can('consulter'), 403);

        return response()->json(['data' => LireTransportsHistoriques::etat()]);
    }

    public function export(Request $r, ExportService $export)
    {
        $this->authorize('reprise.rapport');
        $lignes = $this->requete($r)->with('fichier')->orderBy('annee')->orderBy('id')->limit(50000)->get()->map(fn ($a) => [
            $a->annee, $a->numero ? $a->numero.' '.$a->serie : '', Format::date($a->date_signature), $a->beneficiaire, $a->libelleCategorie(),
            collect($a->produits)->map(fn ($p) => $p['quantite'].' '.$p['libelle'])->implode(', '), $a->nb_produits,
            $a->localite, $a->prefecture, $a->region, $a->itineraire, TransportHistorique::REGIMES[$a->regime] ?? '', $a->fichier->chemin,
        ]);

        return $export->telecharger('Transports lus dans le Drive', ['Année', 'Numéro', 'Signature', 'Bénéficiaire', 'Origine', 'Produits', 'Quantité',
            'Localité', 'Préfecture', 'Région', 'Itinéraire', 'Taxes', 'Fichier'], $lignes, $r->query('format', 'xlsx'));
    }
}
