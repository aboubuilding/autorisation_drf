<?php

namespace App\Repositories;

use App\Enums\StatutDossier;
use App\Models\{AutorisationCoupe, Transport, TransportHistorique, User};
use App\Support\Liste;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Requêtes communes aux transports et aux autorisations de coupe. */
class DossierRepository
{
    public function modele(string $famille): string
    {
        return $famille === 'coupe' ? AutorisationCoupe::class : Transport::class;
    }

    /** Jours couverts par « Ajoutées récemment ». */
    public const RECENTS_JOURS = 30;

    /**
     * Actes de transport lus dans le Drive (DRF TRANSPORT), retenus, avec les filtres de la liste des transports ;
     * null quand un filtre propre aux actes saisis (statut, opérateur, importation, produit, quota) les écarte.
     */
    /** Valeur du filtre opérateur : identifiant d'un opérateur enregistré, ou nom tel qu'il est lu dans un acte du Drive. */
    public static function nomOperateur(?string $valeur): string
    {
        $valeur = trim((string) $valeur);

        return ctype_digit($valeur) ? (string) \App\Models\Operateur::whereKey($valeur)->value('raison_sociale') : $valeur;
    }

    /** Recherche d'opérateurs pour le filtre : opérateurs enregistrés et bénéficiaires des actes de transport du Drive. */
    public function rechercheOperateurs(string $terme, User $user, int $limite = 30): array
    {
        $motif = Liste::motif($terme);
        $enregistres = \App\Models\Operateur::where('actif', true)->when($terme !== '', fn ($q) => $q->where('raison_sociale', 'like', $motif))
            ->orderBy('raison_sociale')->limit($limite)->pluck('raison_sociale', 'id');
        $types = $user->idsTypesAutorises();
        $drive = TransportHistorique::disponibles()->whereNotNull('beneficiaire')->where('beneficiaire', '!=', '')
            ->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))
            ->when($terme !== '', fn ($q) => $q->where('beneficiaire', 'like', $motif))
            ->groupBy('beneficiaire')->orderBy('beneficiaire')->limit($limite)->pluck('beneficiaire');
        $connus = $enregistres->map(fn ($n) => mb_strtolower($n))->flip();

        return array_values(array_filter([
            $enregistres->isEmpty() ? null : ['text' => 'Opérateurs enregistrés', 'children' => $enregistres->map(fn ($n, $id) => ['id' => (string) $id, 'text' => $n])->values()->all()],
            ($d = $drive->reject(fn ($n) => isset($connus[mb_strtolower($n)]))->values())->isEmpty() ? null
                : ['text' => 'Noms lus dans les actes du Drive', 'children' => $d->map(fn ($n) => ['id' => $n, 'text' => $n])->all()],
        ]));
    }

    public function transportsDrive(Request $r, User $user): ?Builder
    {
        if ($r->filled('statut') || $r->filled('produit') || $r->filled('itineraire')
            || $r->filled('source') || $r->input('decision') === 'attente' || $r->boolean('expirees') || $r->input('origine') === 'application') {
            return null;
        }
        $types = $user->idsTypesAutorises();
        $date = 'COALESCE(transports_historiques.date_signature, transports_historiques.date_reference)';

        return TransportHistorique::query()->where('transports_historiques.statut', 'retenu')
            ->where('valide', $r->input('decision') !== 'non')
            ->when($types !== null, fn ($q) => $q->whereIn('type_transport_id', $types))
            ->when($r->filled('type'), fn ($q) => $q->where('type_transport_id', $r->input('type')))
            ->when($r->filled('annee'), fn ($q) => $q->where('annee', (int) $r->input('annee')))
            ->when($r->filled('du'), fn ($q) => $q->whereRaw("$date >= ?", [$r->date('du')->toDateString()]))
            ->when($r->filled('au'), fn ($q) => $q->whereRaw("$date <= ?", [$r->date('au')->toDateString()]))
            ->when($r->filled('numero'), fn ($q) => $q->where('numero', 'like', Liste::motif($r->input('numero'))))
            // Opérateur : le nom lu dans l'acte (bénéficiaire), ou la raison sociale de l'opérateur enregistré choisi
            ->when($r->filled('operateur'), fn ($q) => $q->where('beneficiaire', self::nomOperateur($r->input('operateur'))))
            ->when($r->filled('recherche'), fn ($q) => $q->where(fn ($w) => $w->where('beneficiaire', 'like', Liste::motif($r->input('recherche')))
                ->orWhere('localite', 'like', Liste::motif($r->input('recherche')))))
            ->when($r->boolean('recents'), fn ($q) => $q->where('transports_historiques.created_at', '>=', now()->subDays(self::RECENTS_JOURS)))
            // Autorisation d'importation ou de coupe citée (numéro), ou nature du lien
            ->when($r->filled('importation'), fn ($q) => $q->whereHas('citees', fn ($c) => $c->where('nature', 'importation')->where('numero', 'like', Liste::motif($r->input('importation')))))
            ->when($r->filled('coupe'), fn ($q) => $q->whereHas('citees', fn ($c) => $c->where('nature', 'coupe')->where('numero', 'like', Liste::motif($r->input('coupe')))))
            ->when(in_array($r->input('liee'), ['coupe', 'importation'], true), fn ($q) => $q->whereHas('citees', fn ($c) => $c->where('nature', $r->input('liee'))))
            ->when($r->input('liee') === 'aucune', fn ($q) => $q->whereDoesntHave('citees'));
    }

    /**
     * Liste unique des autorisations de transport : actes saisis dans l'application et actes lus dans le Drive, triés
     * ensemble (date de l'acte, numéro ou date d'ajout), paginés. Chaque élément est un Transport ou un TransportHistorique.
     */
    public function transportsEtDrive(Request $r, User $user, int $parPage = 20): LengthAwarePaginator
    {
        $application = $r->input('origine') === 'drive' ? null : $this->transports($r, $user)
            ->when($r->boolean('recents'), fn ($q) => $q->where('transports.created_at', '>=', now()->subDays(self::RECENTS_JOURS)))
            ->setEagerLoads([])->toBase()
            ->selectRaw("'application' as origine, transports.id, transports.numero_complet as numero, COALESCE(transports.date_signature, DATE(transports.created_at)) as date_tri, transports.created_at as ajoute");
        $drive = $this->transportsDrive($r, $user)?->toBase()
            ->selectRaw("'drive' as origine, transports_historiques.id, transports_historiques.numero as numero, COALESCE(transports_historiques.date_signature, transports_historiques.date_reference) as date_tri, transports_historiques.created_at as ajoute");
        $parties = array_values(array_filter([$application, $drive]));
        if (! $parties) {
            return new LengthAwarePaginator([], 0, $parPage);
        }
        // Total = somme des deux comptes, pris avant l'union (moins coûteux que compter l'union) ; seule la page affichée est lue
        $total = array_sum(array_map(fn ($p) => (clone $p)->count(), $parties));
        $union = array_shift($parties);
        foreach ($parties as $p) {
            $union->unionAll($p);
        }
        $tri = ['numero' => 'numero', 'date' => 'date_tri', 'ajout' => 'ajoute'][$r->string('tri')->toString()] ?? ($r->boolean('recents') ? 'ajoute' : 'date_tri');
        $sens = $r->filled('tri') ? ($r->string('sens')->toString() === 'desc' ? 'desc' : 'asc') : 'desc';
        $numero = max(1, LengthAwarePaginator::resolveCurrentPage());
        $page = new LengthAwarePaginator(
            DB::query()->fromSub($union, 'u')->orderBy($tri, $sens)->orderBy('ajoute', 'desc')->orderBy('id', 'desc')->forPage($numero, $parPage)->get(),
            $total, $parPage, $numero, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
        $page->withQueryString();

        $ids = collect($page->items())->groupBy('origine')->map(fn ($l) => $l->pluck('id'));
        $transports = Transport::with('type', 'operateur', 'dossierSource', 'lignes.produit', 'quittance')->whereIn('id', $ids['application'] ?? [])->get()->keyBy('id');
        $actes = TransportHistorique::with('type', 'citees.coupe')->whereIn('id', $ids['drive'] ?? [])->get()->keyBy('id');

        return $page->setCollection(collect($page->items())->map(fn ($l) => $l->origine === 'drive' ? $actes[$l->id] ?? null : $transports[$l->id] ?? null)->filter()->values());
    }

    public function transports(Request $r, User $user): Builder
    {
        return $this->communs(Transport::query()->with('type', 'operateur', 'dossierSource', 'lignes.produit'), $r, $user)
            ->when($r->filled('operateur'), fn ($q) => ctype_digit((string) $r->input('operateur'))
                ? $q->where('operateur_id', $r->input('operateur'))
                : $q->whereHas('operateur', fn ($o) => $o->where('raison_sociale', $r->input('operateur'))))
            ->when($r->filled('importation'), fn ($q) => $q->whereHas('dossierSource', fn ($s) => $s->where('reference', 'like', Liste::motif($r->input('importation')))))
            ->when($r->filled('produit'), fn ($q) => $q->whereHas('lignes', fn ($l) => $l->where('produit_id', $r->input('produit'))->where('quantite', '>', 0)))
            ->when($r->filled('itineraire'), fn ($q) => $q->where('itineraire_id', $r->input('itineraire')))
            // Les transports saisis sont liés à une importation, jamais à une coupe citée
            ->when($r->filled('coupe') || $r->input('liee') === 'coupe', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($r->input('liee') === 'importation', fn ($q) => $q->whereNotNull('autorisation_importation_id'))
            ->when($r->input('liee') === 'aucune', fn ($q) => $q->whereNull('autorisation_importation_id'));
    }

    public function coupes(Request $r, User $user): Builder
    {
        return $this->communs(AutorisationCoupe::query()->with('type', 'beneficiaire', 'essences.essence'), $r, $user)
            ->when($r->filled('beneficiaire'), fn ($q) => $q->where('beneficiaire_id', $r->input('beneficiaire')))
            ->when($r->filled('prefecture'), fn ($q) => $q->where('prefecture', 'like', Liste::motif($r->input('prefecture'))))
            ->when($r->boolean('recents'), fn ($q) => $q->where('autorisations_coupe.created_at', '>=', now()->subDays(self::RECENTS_JOURS)));
    }

    private function communs(Builder $q, Request $r, User $user): Builder
    {
        $colonne = $q->getModel()::COLONNE_TYPE;

        return $q->dansPortee($user)
            ->when($r->filled('type'), fn ($q) => $q->where($colonne, $r->input('type')))
            ->when($r->filled('annee'), fn ($q) => $q->where(fn ($w) => $w->where('annee', (int) $r->input('annee'))->orWhere(fn ($x) => $x->whereNull('annee')->whereYear('created_at', (int) $r->input('annee')))))
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->input('statut')))
            ->when($r->filled('source'), fn ($q) => $q->where('source', $r->input('source')))
            ->when(in_array($r->input('decision'), ['oui', 'non', 'attente'], true), fn ($q) => $r->input('decision') === 'attente'
                ? $q->emis()->whereNull('dossier_valide') : $q->emis()->where('dossier_valide', $r->input('decision') === 'oui'))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date_signature', '>=', $r->date('du')))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date_signature', '<=', $r->date('au')))
            ->when($r->boolean('expirees'), fn ($q) => $q->emis()->whereDate('date_expiration', '<', today()))
            ->when($r->filled('numero'), fn ($q) => $q->where('numero_complet', 'like', Liste::motif($r->input('numero'))));
    }

    public function compteursStatut(Builder $requete): array
    {
        $comptes = $requete->reorder()->setEagerLoads([])->toBase()->selectRaw('statut, COUNT(*) as n')->groupBy('statut')->pluck('n', 'statut');

        return collect(StatutDossier::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($comptes[$s->value] ?? 0)])->all();
    }
}
