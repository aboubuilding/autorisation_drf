<?php

namespace App\Services;

use App\Enums\TypeAnomalie;
use App\Exceptions\RegleMetier;
use App\Models\{AnomalieRapprochement, AutorisationCoupe, Parametre, Transport, TypeAutorisation, User};

/** Compare la base et le Drive : PDF, JSON, empreinte, trous et doublons de numérotation. */
class RapprochementService
{
    public function __construct(private ArchiveService $archive) {}

    /** @return int nombre d'anomalies ouvertes */
    public function executer(): int
    {
        $disque = $this->archive->disque();
        $detectees = [];
        $noter = function (TypeAnomalie $type, ?string $chemin, ?int $transportId = null) use (&$detectees) {
            $detectees[$type->value.'|'.$chemin] = ['type' => $type, 'chemin' => $chemin, 'transport_id' => $transportId];
        };
        $uuids = [];
        foreach ([Transport::class, AutorisationCoupe::class] as $classe) {
            $classe::withTrashed()->with('type')->chunkById(200, function ($lot) use ($disque, $noter, &$uuids, $classe) {
                foreach ($lot as $d) {
                    $uuids[$d->uuid] = true;
                    if ($d->trashed() || $d->numero_seq === null) {
                        continue;
                    }
                    $tid = $classe === Transport::class ? $d->id : null;
                    $base = $this->archive->cheminBase($d);
                    $pdf = $d->chemin_archive ?: "$base.pdf";
                    if (! $disque->exists($pdf)) {
                        $noter(TypeAnomalie::PdfManquant, $pdf, $tid);
                    } elseif ($d->sha256_pdf && hash('sha256', $disque->get($pdf)) !== $d->sha256_pdf) {
                        $noter(TypeAnomalie::EmpreinteDifferente, $pdf, $tid);
                    }
                    if (! $disque->exists("$base.json")) {
                        $noter(TypeAnomalie::PdfManquant, "$base.json", $tid);
                    }
                }
            });
        }
        foreach ($disque->allFiles() as $chemin) {
            if (str_starts_with($chemin, '_') || ! str_ends_with($chemin, '.json')) {
                continue;
            }
            $json = json_decode($disque->get($chemin), true);
            if (! isset($json['uuid'], $uuids[$json['uuid']])) {
                $noter(TypeAnomalie::JsonOrphelin, $chemin);
            }
        }
        foreach ($this->trous() as $libelle) {
            $noter(TypeAnomalie::TrouNumerotation, $libelle);
        }
        foreach ($this->doublons() as $libelle) {
            $noter(TypeAnomalie::DoublonNumero, $libelle);
        }

        foreach ($detectees as $a) {
            // Une anomalie ouverte, ou ignorée avec motif, n'est pas recréée
            $existe = AnomalieRapprochement::where('type', $a['type']->value)->where('chemin', $a['chemin'])
                ->where(fn ($q) => $q->whereNull('resolue_le')->orWhere('commentaire', 'like', 'Ignorée%'))->exists();
            if (! $existe) {
                AnomalieRapprochement::create($a + ['detectee_le' => now()]);
            }
        }
        foreach (AnomalieRapprochement::whereNull('resolue_le')->get() as $a) {
            if (! isset($detectees[$a->type->value.'|'.$a->chemin])) {
                $a->update(['resolue_le' => now(), 'commentaire' => 'Corrigée (constatée au rapprochement suivant).']);
            }
        }
        Parametre::definir('tache.rapprochement', now()->toDateTimeString(), 'taches');

        return AnomalieRapprochement::whereNull('resolue_le')->count();
    }

    /** Numéros manquants par série et par année. */
    public function trous(): array
    {
        $trous = [];
        foreach (TypeAutorisation::orderBy('id')->get()->groupBy('serie_numero') as $serie => $types) {
            $numeros = collect();
            foreach ($types as $type) {
                [$classe, $colonne] = $type->famille->value === 'coupe' ? [AutorisationCoupe::class, 'type_autorisation_id'] : [Transport::class, 'type_transport_id'];
                // Le numéro d'un dossier supprimé reste utilisé : ce n'est pas un trou
                $numeros = $numeros->concat($classe::withTrashed()->where($colonne, $type->id)->whereNotNull('numero_seq')->get(['annee', 'numero_seq']));
            }
            $groupes = $types->first()->remise_zero_annuelle ? $numeros->groupBy('annee') : collect(['toutes années' => $numeros]);
            foreach ($groupes as $annee => $liste) {
                $presents = $liste->pluck('numero_seq')->flip();
                for ($n = 1, $max = (int) $liste->max('numero_seq'); $n <= $max && count($trous) < 500; $n++) {
                    if (! isset($presents[$n])) {
                        $trous[] = "Série {$serie} — {$annee} — n° {$n}";
                    }
                }
            }
        }

        return $trous;
    }

    private function doublons(): array
    {
        return Transport::whereNotNull('numero_complet')->get(['annee', 'numero_complet'])
            ->concat(AutorisationCoupe::whereNotNull('numero_complet')->get(['annee', 'numero_complet']))
            ->countBy(fn ($d) => "{$d->numero_complet} — {$d->annee}")->filter(fn ($n) => $n > 1)->keys()->all();
    }

    /** action : regenerer_pdf, recreer_json, restaure ou ignorer. */
    public function resoudre(AnomalieRapprochement $a, string $action, string $commentaire, User $user): void
    {
        $dossier = $this->dossier($a);
        if (in_array($action, ['regenerer_pdf', 'recreer_json'], true)) {
            if (! $dossier) {
                throw new RegleMetier('Aucun enregistrement rattaché à cette anomalie.');
            }
            if ($action === 'regenerer_pdf') {
                if ($dossier->source->value !== 'application') {
                    throw new RegleMetier('Le fichier d’origine d’un document importé ne se régénère pas : restaurez-le.');
                }
                \Illuminate\Support\Facades\Storage::disk('local')->delete("documents/{$dossier->uuid}.pdf");
                $dossier->forceFill(['chemin_archive' => null, 'sha256_pdf' => null])->saveQuietly();
                $this->archive->produirePdf($dossier);
                $this->archive->archiver($dossier);
            } else {
                $this->archive->ecrireJson($dossier);
            }
        }
        $libelle = ['regenerer_pdf' => 'PDF régénéré', 'recreer_json' => 'JSON recréé', 'restaure' => 'Fichier restauré', 'ignorer' => 'Ignorée'][$action];
        $a->update(['resolue_le' => now(), 'resolue_par' => $user->id, 'commentaire' => "$libelle : $commentaire"]);
        AuditService::noter('resolution_anomalie', null, null, ['anomalie' => $a->id, 'action' => $action, 'motif' => $commentaire]);
    }

    private function dossier(AnomalieRapprochement $a): Transport|AutorisationCoupe|null
    {
        if ($a->transport_id) {
            return $a->transport;
        }
        if (! $a->chemin || ! preg_match('#(?:^|/)([A-Z0-9_]+)-(\d{4})-(SN)?(\d+)\.(pdf|json)$#', $a->chemin, $m)) {
            return null;
        }
        $type = TypeAutorisation::where('code', $m[1])->where('famille', 'coupe')->first();
        if (! $type) {
            return null;
        }
        // « SN » : acte sans numéro, repéré par son identifiant
        return $m[3] ? AutorisationCoupe::where('type_autorisation_id', $type->id)->find((int) $m[4])
            : AutorisationCoupe::where('type_autorisation_id', $type->id)->where('annee', $m[2])->where('numero_seq', (int) $m[4])->first();
    }
}
