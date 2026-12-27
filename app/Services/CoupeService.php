<?php

namespace App\Services;

use App\Enums\{NatureReference, StatutDossier};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, Signataire, TypeAutorisation, User};
use Illuminate\Support\Facades\DB;

class CoupeService
{
    public function __construct(private LiaisonService $liaisons) {}

    public function enregistrer(?AutorisationCoupe $a, array $data, User $user): AutorisationCoupe
    {
        if ($a && ! $a->estModifiable()) {
            throw new RegleMetier('Une autorisation validée n’est plus modifiable.');
        }
        $type = TypeAutorisation::where('famille', 'coupe')->findOrFail($data['type_autorisation_id']);
        if (! $user->peutVoirType($type->id)) {
            throw new RegleMetier('Ce type d’autorisation ne fait pas partie de votre portée.');
        }

        return DB::transaction(function () use ($a, $data, $user, $type) {
            $a ??= new AutorisationCoupe(['statut' => StatutDossier::Brouillon, 'created_by' => $user->id]);
            $donnees = $data['donnees'] ?? [];
            if (! empty($data['classement'])) {
                $donnees['classement'] = $data['classement'];
            }
            $a->fill(collect($data)->only(['beneficiaire_id', 'autorisation_origine_id', 'nb_pieds', 'volume_m3',
                'superficie_ha', 'lieu_dit', 'commune', 'prefecture', 'region', 'direction_id'])->all());
            // Direction préfectorale : celle choisie, sinon celle de la préfecture saisie
            $a->direction_id = ($data['direction_id'] ?? null) ?: app(DirectionService::class)->pour($a->prefecture)?->id;
            // Préfecture : celle lue dans le texte saisi, sinon celle de la direction choisie
            $a->prefecture_id = DirectionService::prefectureId($a->prefecture)
                ?? ($a->direction_id ? \App\Models\Prefecture::where('direction_id', $a->direction_id)->value('id') : null);
            $a->type_autorisation_id = $type->id;
            $a->plantation_privee = ! empty($data['plantation_privee']);
            $a->donnees = $donnees;
            $a->verifie = false;
            $a->save();

            $a->essences()->delete();
            foreach ($data['essences'] ?? [] as $l) {
                if (! empty($l['essence_id'])) {
                    $a->essences()->create(['essence_id' => $l['essence_id'], 'nb_pieds' => $l['nb_pieds'] ?? null,
                        'volume_m3' => $l['volume_m3'] ?? null]);
                }
            }
            $this->liaisons->references($a, $data['references'] ?? []);
            $this->liaisons->structures($a, $data['structures'] ?? [], 'copie');

            return $a;
        });
    }

    public function erreurs(AutorisationCoupe $a): array
    {
        $a->load('type', 'beneficiaire', 'essences', 'references', 'origine');
        $e = [];
        if (! $a->type->actif) {
            $e[] = 'Ce type d’autorisation est désactivé.';
        }
        if (! $a->beneficiaire) {
            $e[] = 'Le bénéficiaire est obligatoire.';
        }
        if ($a->essences->isEmpty()) {
            $e[] = 'Ajoutez au moins une essence.';
        }
        if ((int) $a->nb_pieds <= 0) {
            $e[] = 'Le nombre de pieds est obligatoire.';
        }
        $parEssence = $a->essences->whereNotNull('nb_pieds');
        if ($parEssence->isNotEmpty() && $parEssence->count() === $a->essences->count() && $parEssence->sum('nb_pieds') !== (int) $a->nb_pieds) {
            $e[] = 'La somme des pieds par essence diffère du nombre total de pieds.';
        }
        if ((float) $a->volume_m3 <= 0) {
            $e[] = 'Le volume (m³) est obligatoire.';
        }
        if (! $a->prefecture) {
            $e[] = 'La préfecture est obligatoire.';
        }
        if ($a->references->where('nature', NatureReference::Demande)->isEmpty()) {
            $e[] = 'La référence « demande » est obligatoire.';
        }
        if ($a->type->champ('renouvellement')) {
            $aOrigine = $a->origine || $a->references->where('nature', NatureReference::AutorisationOrigine)->isNotEmpty();
            if (config('drf.renouvellement_origine_obligatoire') ? ! $a->origine : ! $aOrigine) {
                $e[] = 'Un renouvellement doit être rattaché à l’autorisation d’origine (numéro et date).';
            }
        }
        foreach ((array) $a->type->champ('champs', []) as $champ) {
            if (! empty($champ['requis']) && blank($a->donnees[$champ['cle']] ?? null)) {
                $e[] = "Le champ « {$champ['libelle']} » est obligatoire.";
            }
        }
        if (! Signataire::enVigueur()) {
            $e[] = 'Aucun signataire en vigueur.';
        }

        return $e;
    }

    public function verrouiller(AutorisationCoupe $a): void {}

    public function figer(AutorisationCoupe $a): void {}

    public function apresChangement(AutorisationCoupe $a): void {}

    /** Brouillon de renouvellement pré-rempli depuis l'autorisation d'origine (RG23). */
    public function renouveler(AutorisationCoupe $origine, User $user): AutorisationCoupe
    {
        if (! $origine->estEmis()) {
            throw new RegleMetier('Seule une autorisation validée peut être renouvelée.');
        }
        $type = TypeAutorisation::where('famille', 'coupe')->where('actif', true)->get()
            ->first(fn ($t) => $t->champ('renouvellement'))
            ?? throw new RegleMetier('Aucun type de renouvellement n’est configuré.');
        $origine->load('essences', 'structures');

        return DB::transaction(function () use ($origine, $user, $type) {
            $a = $this->enregistrer(null, $origine->only(['beneficiaire_id', 'nb_pieds', 'volume_m3', 'superficie_ha',
                'lieu_dit', 'commune', 'prefecture', 'region', 'direction_id', 'plantation_privee']) + [
                    'type_autorisation_id' => $type->id, 'autorisation_origine_id' => $origine->id,
                    'essences' => $origine->essences->map->only(['essence_id', 'nb_pieds', 'volume_m3'])->all(),
                    'structures' => $origine->structures->pluck('structure_id')->all(),
                    'references' => [
                        ['nature' => 'demande', 'date_reference' => today()->toDateString()],
                        ['nature' => 'autorisation_origine', 'numero' => $origine->numero_complet,
                            'date_reference' => $origine->date_signature?->toDateString()],
                    ],
                ], $user);
            AuditService::noter('renouvellement', $a, null, ['origine' => $origine->numero_complet]);

            return $a;
        });
    }
}
