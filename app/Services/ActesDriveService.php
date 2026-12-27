<?php

namespace App\Services;

use App\Enums\StatutElement;
use App\Models\{AutorisationCoupe, ElementImport, Transport, User};
use Illuminate\Support\Collection;

/** Tous les documents présents sur le Drive, rapprochés de ce que l'application en a repris. */
class ActesDriveService
{
    public function __construct(private ArchiveService $archive) {}

    /**
     * Fichiers Word, PDF et images du Drive, hors dossiers de l'application (préfixe « _ » et rangement par type).
     *
     * @return string[]
     */
    /** Le parcours du Drive est long (plusieurs secondes) : la liste est gardée dix minutes, ou relue sur demande. */
    public const CACHE = 'actes_drive.fichiers';

    public function fichiers(bool $actualiser = false): array
    {
        if ($actualiser) {
            \Illuminate\Support\Facades\Cache::forget(self::CACHE);
        }

        return \Illuminate\Support\Facades\Cache::remember(self::CACHE, 600, fn () => $this->parcourir());
    }

    private function parcourir(): array
    {
        $types = \App\Models\TypeAutorisation::pluck('code')->all();

        // Le parcours ne descend que dans les dossiers utiles : pas dans les dossiers de l'application (« _… »,
        // types à la racine) ni dans TRANSPORTS/<origine>, qui contiennent des milliers de copies d'anciens transports
        $disque = $this->archive->disque();
        $dossiers = [];
        foreach ($disque->directories() as $d) {
            if ($d === ArchiveService::TRANSPORTS) {
                array_push($dossiers, ...array_filter($disque->directories($d), fn ($s) => in_array(basename($s), $types, true)));
            } elseif (! str_starts_with($d, '_') && ! in_array($d, $types, true)) {
                $dossiers[] = $d;
            }
        }
        $tous = array_merge([], ...array_map(fn ($d) => $disque->allFiles($d), $dossiers));

        return array_values(array_filter($tous, function (string $f) use ($types) {
            [$racine, $sous] = array_pad(explode('/', $f), 2, '');
            // TRANSPORTS/<origine> : anciens transports (écran à part). COUPES/<type> et TRANSPORTS/<type> : seuls les
            // originaux rangés, pas les documents établis par l'application (<TYPE>-<année>-<numéro>) ni leurs pièces
            if ($racine === ArchiveService::TRANSPORTS && ! in_array($sous, $types, true)) {
                return false;
            }
            if (in_array($racine, [ArchiveService::COUPES, ArchiveService::TRANSPORTS], true)
                && (preg_match('#(?:^|/)[A-Z0-9_]+-\d{4}-(?:\d+|SN\d+)\.[a-z]+$#', $f) || str_contains($f, '/pieces/'))) {
                return false;
            }

            return str_contains($f, '/') && ! str_starts_with($racine, '_') && ! in_array($racine, $types, true)
                && ! str_starts_with(basename($f), '~')
                && preg_match('/\.(docx?|docm|pdf|jpe?g|png)$/i', $f);
        }));
    }

    /** Une ligne par fichier : [chemin, dossier, nom, statut, element, acte]. */
    public function lignes(User $user, bool $actualiser = false): Collection
    {
        $colonnes = ['id', 'lot_id', 'chemin', 'statut', 'transport_id', 'donnees_extraites'];
        $elements = ElementImport::orderBy('id')->get($colonnes)->groupBy('chemin')
            // La version reprise l'emporte sur les autres lectures du même fichier
            ->map(fn ($g) => $g->first(fn ($e) => $e->statut === StatutElement::Valide) ?? $g->last());
        // Copies rangées dans COUPES/<type>/<année>/ par la surveillance : rattachées à leur lecture
        $parId = ElementImport::whereIn('id', \App\Models\FichierSurveille::whereNotNull('chemin_classe')->pluck('element_id'))->get($colonnes)->keyBy('id');
        foreach (\App\Models\FichierSurveille::whereNotNull('chemin_classe')->get(['chemin_classe', 'element_id']) as $f) {
            if ($e = $parId->get($f->element_id)) {
                $elements[$f->chemin_classe] = $elements[$e->chemin] ?? $e;
            }
        }
        $coupes = AutorisationCoupe::with('type:id,code,libelle,famille', 'beneficiaire:id,raison_sociale')
            ->get(['id', 'type_autorisation_id', 'beneficiaire_id', 'numero_complet', 'statut', 'dossier_valide', 'date_signature', 'annee', 'source'])->keyBy('id');
        $transports = Transport::with('type:id,code,libelle,famille', 'operateur:id,raison_sociale')
            ->get(['id', 'type_transport_id', 'operateur_id', 'numero_complet', 'statut', 'dossier_valide', 'date_signature', 'annee', 'source'])->keyBy('id');
        $portee = $user->idsTypesAutorises();
        $toutVoir = $user->canAny(['brouillon.gerer', 'reprise.verifier', 'stats.tous']);

        // Copies exactes écartées à l'inventaire d'un lot
        $copies = \App\Models\LotImport::where('statut', '!=', 'annule')->pluck('notes')
            ->flatMap(fn ($n) => json_decode((string) $n, true)['doublons_exacts'] ?? [])->flip();

        return collect($this->fichiers($actualiser))->map(function (string $chemin) use ($elements, $coupes, $transports, $portee, $toutVoir, $copies) {
            $e = $elements[$chemin] ?? null;
            $acte = $e?->transport_id ? $transports->get($e->transport_id) : $coupes->get($e?->donnees_extraites['crees']['coupe_id'] ?? 0);
            // Portée par type ; un fichier sans dossier est montré à ceux qui saisissent ou reprennent, et au directeur
            if ($acte ? ($portee !== null && ! in_array($acte->getAttribute($acte::COLONNE_TYPE), $portee)) : ! $toutVoir) {
                return null;
            }
            $statut = match (true) {
                $acte !== null => 'repris',
                $e === null => $copies->has($chemin) ? 'doublon' : 'nouveau',
                $e->statut === StatutElement::Doublon => 'doublon',
                $e->statut === StatutElement::Rejete => 'rejete',
                default => 'a_reprendre',
            };

            return ['chemin' => $chemin, 'dossier' => dirname($chemin), 'nom' => basename($chemin), 'statut' => $statut, 'element' => $e, 'acte' => $acte];
        })->filter()->sortBy('chemin', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public const STATUTS = ['repris' => 'Repris', 'a_reprendre' => 'À reprendre', 'nouveau' => 'Nouveau sur le Drive',
        'doublon' => 'Doublon', 'rejete' => 'Non repris'];
}
