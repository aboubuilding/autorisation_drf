<?php

namespace App\Services;

use App\Enums\StatutSource;
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationSource, Produit, User};
use Illuminate\Support\Facades\DB;

/** Autorisations d'importation, de prélèvement et autres dossiers source. */
class SourceService
{
    public function __construct(private QuotaService $quota, private LiaisonService $liaisons) {}

    public function enregistrer(?AutorisationSource $s, array $data, User $user): AutorisationSource
    {
        if (! $user->peutVoirType((int) $data['type_transport_id'])) {
            throw new RegleMetier('Ce type de transport ne fait pas partie de votre portée.');
        }
        if ($s?->statut === StatutSource::Annulee) {
            throw new RegleMetier('Un dossier annulé n’est plus modifiable.');
        }

        return DB::transaction(function () use ($s, $data, $user) {
            $s && AutorisationSource::whereKey($s->id)->lockForUpdate()->first();
            $lignes = collect($data['lignes'])->filter(fn ($l) => ! empty($l['produit_id']))
                ->mapWithKeys(fn ($l) => [(int) $l['produit_id'] => (int) $l['quantite_autorisee']]);
            $anterieures = collect($data['lignes'])->filter(fn ($l) => ! empty($l['produit_id']))
                ->mapWithKeys(fn ($l) => [(int) $l['produit_id'] => (int) ($l['quantite_anterieure'] ?? 0)]);
            if ($lignes->isEmpty()) {
                throw new RegleMetier('Ajoutez au moins une ligne de produit.');
            }
            $champs = collect($data)->only(['type_transport_id', 'operateur_id', 'nature_source', 'reference',
                'date_autorisation', 'provenance_localite', 'provenance_prefecture', 'provenance_region',
                'provenance_pays', 'observations'])->all();

            if ($s) {
                if ($s->transports()->exists() && ((int) $champs['type_transport_id'] !== $s->type_transport_id
                    || (int) $champs['operateur_id'] !== $s->operateur_id)) {
                    throw new RegleMetier('Le type et l’opérateur ne changent plus dès qu’un transport est rattaché.');
                }
                $this->controlerQuantites($s, $lignes->all(), $anterieures->all(), $data['motif'] ?? null);
                $s->update($champs);
            } else {
                $s = AutorisationSource::create($champs + ['statut' => StatutSource::Ouverte, 'created_by' => $user->id]);
            }

            $s->lignes()->whereNotIn('produit_id', $lignes->keys())->delete();
            foreach ($lignes as $produitId => $q) {
                $s->lignes()->updateOrCreate(['produit_id' => $produitId], ['quantite_autorisee' => $q, 'quantite_anterieure' => $anterieures[$produitId] ?? 0]);
            }
            if (array_key_exists('references', $data)) {
                $this->liaisons->references($s, $data['references'] ?? []);
            }
            $this->quota->majStatut($s);

            return $s;
        });
    }

    /** Une quantité autorisée ne passe jamais sous le déjà transporté ; toute modification est motivée. */
    private function controlerQuantites(AutorisationSource $s, array $lignes, array $anterieures, ?string $motif): void
    {
        $situation = $this->quota->situation($s);
        $changements = [];
        $avant = $s->lignes()->pluck('quantite_anterieure', 'produit_id');
        foreach ($situation as $produitId => $info) {
            $nouveau = $lignes[$produitId] ?? 0;
            $ancienne = (int) ($avant[$produitId] ?? 0);
            $anterieure = (int) ($anterieures[$produitId] ?? 0);
            $deja = $info['deja'] - $ancienne + $anterieure;
            if ($nouveau < $deja) {
                throw new RegleMetier("« {$info['produit']->libelle_court} » : la quantité ne peut pas être inférieure au déjà transporté ({$deja}).");
            }
            if ($anterieure !== $ancienne) {
                $changements["{$info['produit']->libelle_court} (antérieur)"] = [$ancienne, $anterieure];
            }
            if ($nouveau !== $info['total']) {
                $changements[$info['produit']->libelle_court] = [$info['total'], $nouveau];
            }
        }
        if ($changements) {
            if (blank($motif)) {
                throw new RegleMetier('Indiquez le motif de la modification des quantités autorisées.');
            }
            AuditService::noter('modification_quantites', $s,
                array_map(fn ($c) => $c[0], $changements), array_map(fn ($c) => $c[1], $changements) + ['motif' => $motif]);
        }
    }

    public function annuler(AutorisationSource $s, string $motif): void
    {
        if (blank($motif)) {
            throw new RegleMetier('Le motif est obligatoire.');
        }
        if ($s->transports()->emis()->exists()) {
            throw new RegleMetier('Ce dossier porte des transports validés : annulez-les d’abord.');
        }
        $s->update(['statut' => StatutSource::Annulee,
            'observations' => trim($s->observations."\nAnnulé le ".now()->format('d/m/Y').' : '.$motif)]);
        AuditService::noter('annulation', $s, null, ['motif' => $motif]);
    }
}
