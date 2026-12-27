<?php

namespace App\Services;

use App\Enums\{SourceDonnee, StatutDossier};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationCoupe, AutorisationSource, Essence, ExecutionConsolidation, Operateur, Parametre, Produit, Quittance, Transport, TypeAutorisation};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, File};

/** Instance centrale : lit les JSON des dossiers Drive des postes. Import idempotent par UUID. */
class ConsolidationService
{
    public function __construct(private NumerotationService $numerotation, private QuotaService $quota) {}

    public function dossiers(): array
    {
        return json_decode((string) Parametre::valeur('consolidation_dossiers'), true) ?: [];
    }

    public function ajouterDossier(string $chemin, ?string $posteCode): void
    {
        if (! is_dir($chemin)) {
            throw new RegleMetier('Dossier introuvable sur ce poste.');
        }
        $liste = collect($this->dossiers())->reject(fn ($d) => $d['chemin'] === $chemin)->push(['chemin' => $chemin, 'poste' => $posteCode]);
        Parametre::definir('consolidation_dossiers', json_encode($liste->values()), 'consolidation');
    }

    /** @param string[]|null $fichiers limite l'exécution à ces fichiers (relance des erreurs) */
    public function executer(string $dossier, ?string $posteCode = null, ?array $fichiers = null): ExecutionConsolidation
    {
        $execution = ExecutionConsolidation::create(['dossier' => $dossier, 'poste_code' => $posteCode, 'debut_le' => now()]);
        $lus = $importes = $ignores = 0;
        $erreurs = [];
        $chemins = $fichiers ?? (is_dir($dossier) ? collect(File::allFiles($dossier))
            ->filter(fn ($f) => $f->getExtension() === 'json' && ! str_starts_with($f->getRelativePathname(), '_'))
            ->map->getPathname()->values()->all() : []);
        if (! is_dir($dossier)) {
            $erreurs[] = ['fichier' => $dossier, 'message' => 'Dossier introuvable.'];
        }
        foreach ($chemins as $chemin) {
            $lus++;
            try {
                $json = json_decode(File::get($chemin), true, 512, JSON_THROW_ON_ERROR);
                DB::transaction(fn () => $this->importer($json)) ? $importes++ : $ignores++;
            } catch (\Throwable $e) {
                $erreurs[] = ['fichier' => $chemin, 'message' => mb_substr($e->getMessage(), 0, 300)];
            }
        }
        $execution->update(['fin_le' => now(), 'fichiers_lus' => $lus, 'importes' => $importes, 'ignores' => $ignores, 'erreurs' => $erreurs]);
        AuditService::noter('consolidation', null, null, compact('dossier', 'lus', 'importes', 'ignores'));

        return $execution;
    }

    /** @return bool vrai si l'enregistrement a été créé ou mis à jour */
    public function importer(array $j): bool
    {
        foreach (['uuid', 'type', 'annee', 'numero', 'statut'] as $cle) {
            if (! isset($j[$cle])) {
                throw new RegleMetier("Champ « $cle » absent du JSON.");
            }
        }
        $type = TypeAutorisation::where('code', $j['type'])->first() ?? throw new RegleMetier("Type inconnu : {$j['type']}.");
        $classe = $type->famille->value === 'coupe' ? AutorisationCoupe::class : Transport::class;
        $annule = $j['statut'] === 'annule';

        $supprime = $j['statut'] === 'supprime';
        if ($existant = $classe::withTrashed()->where('uuid', $j['uuid'])->first()) {
            if ($supprime && ! $existant->trashed()) {
                $existant->delete();
                if ($existant instanceof Transport && $existant->dossierSource) {
                    $this->quota->majStatut($existant->dossierSource);
                }

                return true;
            }
            if ($annule && $existant->statut !== StatutDossier::Annule) {
                $existant->update(['statut' => StatutDossier::Annule, 'motif_annulation' => $j['annulation']['motif'] ?? 'Annulé sur le poste',
                    'annule_le' => $j['annulation']['date'] ?? now()]);
                if ($existant instanceof Transport && $existant->dossierSource) {
                    $this->quota->majStatut($existant->dossierSource);
                }

                return true;
            }

            return false;
        }

        if ($supprime) {
            return false;
        }

        $date = isset($j['date_signature']) ? Carbon::parse($j['date_signature']) : null;
        $commun = [
            'uuid' => $j['uuid'], 'annee' => (int) $j['annee'], 'numero_seq' => (int) $j['numero'], 'numero_complet' => $j['numero_complet'],
            'statut' => $annule ? StatutDossier::Annule : StatutDossier::Valide, 'source' => SourceDonnee::tryFrom($j['source'] ?? '') ?? SourceDonnee::Importe,
            'verifie' => true, 'dossier_valide' => $j['dossier_valide'] ?? null, 'poste_id' => $j['poste'] ?? null, 'date_signature' => $date, 'date_expiration' => $j['date_expiration'] ?? null,
            'valide_le' => $date, 'sha256_pdf' => $j['sha256_pdf'] ?? null, 'motif_annulation' => $j['annulation']['motif'] ?? null,
            'annule_le' => $j['annulation']['date'] ?? null,
        ];

        if ($classe === AutorisationCoupe::class) {
            $a = AutorisationCoupe::create($commun + [
                'type_autorisation_id' => $type->id, 'beneficiaire_id' => $this->operateur($j['beneficiaire'] ?? null, 'particulier')?->id,
                'nb_pieds' => $j['nb_pieds'] ?? null, 'volume_m3' => $j['volume_m3'] ?? null, 'superficie_ha' => $j['superficie_ha'] ?? null,
            ] + array_intersect_key($j['lieu'] ?? [], array_flip(['lieu_dit', 'commune', 'prefecture', 'region'])));
            foreach ($j['essences'] ?? [] as $nom) {
                $e = Essence::firstOrCreate(['nom_scientifique' => $nom], ['nom_commun' => $nom]);
                $a->essences()->create(['essence_id' => $e->id]);
            }
        } else {
            $operateur = $this->operateur($j['operateur'] ?? null) ?? throw new RegleMetier('Opérateur absent.');
            $imp = $j['importation'] ?? throw new RegleMetier('Importation absente.');
            $source = AutorisationSource::withTrashed()->firstOrCreate(['reference' => $imp['reference']], [
                'type_transport_id' => $type->id, 'operateur_id' => $operateur->id, 'nature_source' => $imp['nature'] ?? 'importation',
                'date_autorisation' => $imp['date'], 'provenance_localite' => $imp['provenance'] ?? null, 'source' => SourceDonnee::Importe,
            ]);
            $quittance = empty($j['quittance']) ? null : Quittance::firstOrCreate(['numero' => $j['quittance']['numero']],
                ['autorisation_importation_id' => $source->id, 'date_quittance' => $j['quittance']['date']]);
            $t = Transport::create($commun + [
                'type_transport_id' => $type->id, 'operateur_id' => $operateur->id, 'autorisation_importation_id' => $source->id,
                'quittance_id' => $quittance?->id, 'itineraire_texte' => implode(', ', $j['itineraire'] ?? []), 'vehicule' => $j['vehicule'] ?? null,
            ]);
            $quantites = collect($j['lignes'] ?? [])->pluck('quantite', 'produit');
            foreach ($quantites->keys()->merge(array_keys($j['autorisations'] ?? []))->unique() as $code) {
                $produit = Produit::firstOrCreate(['code' => $code], ['designation_longue' => $code, 'libelle_court' => $code]);
                $autorise = $j['autorisations'][$code] ?? null;
                if ($autorise !== null) {
                    $source->lignes()->firstOrCreate(['produit_id' => $produit->id], ['quantite_autorisee' => $autorise, 'quantite_anterieure' => $j['anterieur'][$code] ?? 0]);
                }
                $t->lignes()->create(['produit_id' => $produit->id, 'quantite' => (int) ($quantites[$code] ?? 0)]);
            }
            $this->quota->majStatut($source);
        }
        // Les compteurs sont repositionnés sur le plus grand numéro importé
        $this->numerotation->positionner($type, (int) $j['annee'], (int) $j['numero']);

        return true;
    }

    private function operateur(?string $nom, string $type = 'etablissement'): ?Operateur
    {
        return $nom ? Operateur::firstOrCreate(['raison_sociale' => $nom], ['type_personne' => $type]) : null;
    }
}
