<?php

namespace App\Services;

use App\Enums\{StatutDossier, StatutSource};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationSource, Itineraire, Quittance, Signataire, Transport, User};
use Illuminate\Support\Facades\DB;

class TransportService
{
    public function __construct(private QuotaService $quota, private LiaisonService $liaisons) {}

    /** Création ou modification d'un brouillon (assistant de saisie). */
    public function enregistrer(?Transport $t, array $data, User $user): Transport
    {
        if ($t && ! $t->estModifiable()) {
            throw new RegleMetier('Un transport validé n’est plus modifiable : annulez-le puis créez un nouveau transport.');
        }
        $source = AutorisationSource::findOrFail($data['autorisation_importation_id']);
        if (! $user->peutVoirType($source->type_transport_id)) {
            throw new RegleMetier('Ce type de transport ne fait pas partie de votre portée.');
        }

        return DB::transaction(function () use ($t, $data, $user, $source) {
            $quittanceId = $data['quittance_id'] ?? null;
            if (! empty($data['quittance_numero'])) {
                $quittanceId = app(QuittanceService::class)->creer($source, [
                    'numero' => $data['quittance_numero'], 'date_quittance' => $data['quittance_date'],
                    'montant' => $data['quittance_montant'] ?? null,
                ])->id;
            }
            $texte = trim($data['itineraire_texte'] ?? '');
            if ($texte === '' && ! empty($data['itineraire_id'])) {
                $texte = (string) Itineraire::find($data['itineraire_id'])?->texte_complet;
            }

            $t ??= new Transport(['statut' => StatutDossier::Brouillon, 'created_by' => $user->id]);
            $t->fill([
                'type_transport_id' => $source->type_transport_id, 'autorisation_importation_id' => $source->id,
                'operateur_id' => $source->operateur_id, 'quittance_id' => $quittanceId,
                'itineraire_id' => $data['itineraire_id'] ?? null, 'itineraire_texte' => $texte ?: null,
                'vehicule' => $data['vehicule'] ?? null, 'prefecture_suivi_id' => $data['prefecture_suivi_id'] ?? null,
            ]);
            // Une modification remet le dossier en saisie : il devra être revérifié
            $t->verifie = false;
            $t->save();

            $t->lignes()->delete();
            foreach ($data['quantites'] ?? [] as $produitId => $q) {
                if ((int) $q > 0) {
                    $t->lignes()->create(['produit_id' => $produitId, 'quantite' => (int) $q]);
                }
            }
            $this->liaisons->references($t, $data['references'] ?? []);
            $this->liaisons->structures($t, array_merge(
                array_filter([$data['prefecture_suivi_id'] ?? null]), $data['structures'] ?? []), 'suivi');

            return $t;
        });
    }

    /** Erreurs bloquantes avant soumission ou validation. */
    public function erreurs(Transport $t): array
    {
        $t->load('dossierSource.lignes', 'quittance', 'type', 'lignes');
        $source = $t->dossierSource;
        $erreurs = [];
        if (! $source) {
            return ['Le dossier source (autorisation d’importation) est obligatoire.'];
        }
        if (! $t->type->actif) {
            $erreurs[] = 'Ce type d’autorisation est désactivé.';
        }
        if ($source->statut === StatutSource::Annulee) {
            $erreurs[] = 'Le dossier source est annulé.';
        }
        if ($source->type_transport_id !== $t->type_transport_id || $source->operateur_id !== $t->operateur_id) {
            $erreurs[] = 'Le dossier source doit être du même type et du même opérateur.';
        }
        if (! $t->quittance) {
            $erreurs[] = 'La quittance est obligatoire.';
        } elseif ($t->quittance->autorisation_importation_id !== $source->id) {
            $erreurs[] = 'La quittance n’appartient pas à ce dossier source.';
        } elseif (Transport::where('quittance_id', $t->quittance_id)->where('id', '!=', $t->id)
            ->whereIn('statut', StatutDossier::emis())->exists()) {
            $erreurs[] = 'La quittance est déjà utilisée par un autre transport.';
        }
        $quantites = $t->lignes->pluck('quantite', 'produit_id')->all();
        if (array_sum($quantites) <= 0) {
            $erreurs[] = 'Saisissez au moins une quantité.';
        }
        if ($t->type->suivi_quota) {
            $erreurs = array_merge($erreurs, $this->quota->depassements($source, $quantites, $t->id));
        }
        if (! $t->itineraire_texte) {
            $erreurs[] = 'L’itinéraire est obligatoire.';
        }
        if (! Signataire::enVigueur()) {
            $erreurs[] = 'Aucun signataire en vigueur.';
        }

        return $erreurs;
    }

    /** Verrou sur le dossier source : deux validations ne consomment pas le même quota. */
    public function verrouiller(Transport $t): void
    {
        AutorisationSource::whereKey($t->autorisation_importation_id)->lockForUpdate()->first();
    }

    /** Fige total, déjà transporté et restant sur chaque produit du dossier source (RG05). */
    public function figer(Transport $t): void
    {
        $quantites = $t->lignes()->pluck('quantite', 'produit_id');
        foreach ($this->quota->situation($t->dossierSource, $t->id) as $produitId => $s) {
            $q = (int) ($quantites[$produitId] ?? 0);
            $t->lignes()->updateOrCreate(['produit_id' => $produitId], [
                'quantite' => $q, 'total_autorise' => $s['total'], 'deja_transporte' => $s['deja'],
                'restant' => max(0, $s['restant'] - $q),
            ]);
        }
        $t->unsetRelation('lignes');
    }

    public function apresChangement(Transport $t): void
    {
        if ($t->dossierSource) {
            $this->quota->majStatut($t->dossierSource);
        }
    }

    /** Copie en brouillon (la quittance, à usage unique, n'est pas reprise). */
    public function dupliquer(Transport $t, User $user): Transport
    {
        $t->load('lignes', 'references', 'structures');

        return DB::transaction(function () use ($t, $user) {
            $n = Transport::create([
                'type_transport_id' => $t->type_transport_id, 'autorisation_importation_id' => $t->autorisation_importation_id,
                'operateur_id' => $t->operateur_id, 'itineraire_id' => $t->itineraire_id,
                'itineraire_texte' => $t->itineraire_texte, 'vehicule' => $t->vehicule,
                'prefecture_suivi_id' => $t->prefecture_suivi_id, 'statut' => StatutDossier::Brouillon, 'created_by' => $user->id,
            ]);
            foreach ($t->lignes->where('quantite', '>', 0) as $l) {
                $n->lignes()->create(['produit_id' => $l->produit_id, 'quantite' => $l->quantite]);
            }
            foreach ($t->structures as $s) {
                $n->structures()->create($s->only('structure_id', 'role', 'ordre'));
            }
            AuditService::noter('duplication', $n, null, ['origine' => $t->libelleNumero()]);

            return $n;
        });
    }
}
