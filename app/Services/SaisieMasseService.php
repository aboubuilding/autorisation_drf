<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, AutorisationSource, Operateur, Transport, TypeAutorisation, User};
use Illuminate\Support\Facades\DB;

/** Crée en une fois les brouillons saisis en masse : tout ou rien, l'erreur désigne la ligne. */
class SaisieMasseService
{
    public function __construct(private TransportService $transports, private CoupeService $coupes, private QuotaService $quota) {}

    public function creer(TypeAutorisation $type, array $data, User $user): array
    {
        if (! $user->peutVoirType($type->id)) {
            throw new RegleMetier('Ce type ne fait pas partie de votre portée.');
        }
        $coupe = $type->famille->value === 'coupe';
        // Les lignes laissées vides sont ignorées
        $lignes = array_values(array_filter($data['lignes'], fn ($l) => $coupe
            ? filled($l['nom'] ?? null)
            : array_sum(array_map('intval', $l['quantites'] ?? [])) > 0));
        if (! $lignes) {
            throw new RegleMetier($coupe ? 'Saisissez au moins un bénéficiaire.' : 'Saisissez au moins une ligne avec des quantités.');
        }

        return DB::transaction(function () use ($type, $data, $user, $coupe, $lignes) {
            $source = null;
            if (! $coupe) {
                $source = AutorisationSource::where('type_transport_id', $type->id)->lockForUpdate()->find($data['autorisation_importation_id'] ?? null)
                    ?? throw new RegleMetier('Choisissez l’autorisation d’importation.');
                // Le quota est contrôlé sur la somme des lignes, pas ligne par ligne
                $sommes = [];
                foreach ($lignes as $l) {
                    foreach ($l['quantites'] as $produit => $q) {
                        $sommes[$produit] = ($sommes[$produit] ?? 0) + (int) $q;
                    }
                }
                if ($erreurs = $this->quota->depassements($source, $sommes)) {
                    throw new RegleMetier(implode(' ', $erreurs));
                }
            }
            $crees = [];
            foreach ($lignes as $i => $l) {
                try {
                    $crees[] = $coupe ? $this->coupe($type, $data, $l, $user) : $this->transport($source, $data, $l, $user);
                } catch (RegleMetier $e) {
                    throw new RegleMetier('Ligne '.($i + 1).' : '.$e->getMessage());
                }
            }

            return $crees;
        });
    }

    private function transport(AutorisationSource $source, array $data, array $l, User $user): Transport
    {
        if (filled($l['quittance_numero'] ?? null) && blank($l['quittance_date'] ?? null)) {
            throw new RegleMetier('indiquez la date de la quittance.');
        }
        return $this->transports->enregistrer(null, [
            'autorisation_importation_id' => $source->id, 'quantites' => $l['quantites'],
            'quittance_numero' => $l['quittance_numero'] ?? null, 'quittance_date' => $l['quittance_date'] ?? null,
            'vehicule' => $l['vehicule'] ?? null, 'itineraire_id' => $data['itineraire_id'] ?? null,
            'prefecture_suivi_id' => $data['prefecture_suivi_id'] ?? null,
        ], $user);
    }

    private function coupe(TypeAutorisation $type, array $data, array $l, User $user): AutorisationCoupe
    {
        $operateur = Operateur::firstOrCreate(['raison_sociale' => trim($l['nom'])], array_filter([
            'type_personne' => 'particulier', 'civilite_directeur' => $l['civilite'] ?? null,
            'telephone' => $l['telephone'] ?? null, 'domicile' => $l['domicile'] ?? null]));
        return $this->coupes->enregistrer(null, [
            'type_autorisation_id' => $type->id, 'beneficiaire_id' => $operateur->id, 'plantation_privee' => true,
            'essences' => ! empty($data['essence_id']) ? [['essence_id' => $data['essence_id']]] : [],
            'references' => ! empty($l['date_demande']) ? [['nature' => 'demande', 'date_reference' => $l['date_demande']]] : [],
        ] + collect($l)->only(['nb_pieds', 'volume_m3', 'superficie_ha', 'lieu_dit', 'commune', 'prefecture', 'region'])->all(), $user);
    }
}
