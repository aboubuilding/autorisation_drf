<?php

namespace App\Services;

use App\Enums\StatutDossier;
use App\Jobs\ArchiverDossier;
use App\Models\{AutorisationCoupe, FichierArchive, Parametre, Transport, TypeAutorisation};
use App\Services\Document\DocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Log, Storage};
use Illuminate\Support\Str;

/** Archive Drive : PDF, JSON et empreinte SHA-256 (RG13). La base reste la source de vérité. */
class ArchiveService
{
    public function __construct(private DocumentService $documents) {}

    public function disque()
    {
        return Storage::disk('archive');
    }

    /** Dossiers de tête : COUPES/<type>/<année>/ et TRANSPORTS/<type>/<année>/. */
    public const COUPES = 'COUPES';

    public const TRANSPORTS = 'TRANSPORTS';

    public static function dossierFamille(TypeAutorisation $type): string
    {
        return $type->famille->value === 'transport' ? self::TRANSPORTS : self::COUPES;
    }

    public function dossierRelatif(TypeAutorisation $type, int $annee, ?string $classement = null): string
    {
        $classement ??= $type->classement;
        $sous = Parametre::valeur('archive_dossier_classement') && $classement ? '/'.Str::slug($classement) : '';

        return self::dossierFamille($type)."/{$type->code}{$sous}/{$annee}";
    }

    public function nomBase(Transport|AutorisationCoupe $d): string
    {
        // Acte sans numéro (ancien document repris) : repéré par son identifiant, « SN » = sans numéro
        return $d->numero_seq === null
            ? sprintf('%s-%d-SN%06d', $d->type->code, $d->annee, $d->id)
            : sprintf('%s-%d-%0'.$d->type->longueur_numero.'d', $d->type->code, $d->annee, $d->numero_seq);
    }

    public function cheminBase(Transport|AutorisationCoupe $d): string
    {
        // Un dossier déjà archivé garde sa place (ancien rangement <type>/<année>/ compris)
        if ($d->chemin_archive && preg_match('#^(.+)\.[A-Za-z0-9]+$#', $d->chemin_archive, $m) && basename($m[1]) === $this->nomBase($d)) {
            return $m[1];
        }

        return $this->dossierRelatif($d->type, $d->annee, $d->donnees['classement'] ?? null).'/'.$this->nomBase($d);
    }

    /** Copie locale de référence, réimprimée à l'identique (RG11). */
    private function cheminLocal(Model $d): string
    {
        return "documents/{$d->uuid}.pdf";
    }

    public function pdfContenu(Transport|AutorisationCoupe $d): string
    {
        $local = Storage::disk('local');
        if ($local->exists($this->cheminLocal($d))) {
            return $local->get($this->cheminLocal($d));
        }
        try {
            if ($d->chemin_archive && $this->disque()->exists($d->chemin_archive)) {
                return $this->disque()->get($d->chemin_archive);
            }
        } catch (\Throwable $e) {
            Log::warning('Archive inaccessible : '.$e->getMessage());
        }

        return $this->produirePdf($d);
    }

    public function produirePdf(Transport|AutorisationCoupe $d): string
    {
        $pdf = $this->documents->pdf($d);
        Storage::disk('local')->put($this->cheminLocal($d), $pdf);
        $d->sha256_pdf = hash('sha256', $pdf);
        $d->saveQuietly();

        return $pdf;
    }

    /** Archivage qui ne bloque jamais l'opération : mis en file et réessayé en cas d'échec. */
    public function archiverSansEchec(Transport|AutorisationCoupe $d): bool
    {
        try {
            $this->archiver($d);

            return true;
        } catch (\Throwable $e) {
            Log::error("Archivage de {$d->libelleNumero()} impossible : ".$e->getMessage());
            ArchiverDossier::dispatch($d->getMorphClass(), $d->getKey())->delay(now()->addMinutes(5));

            return false;
        }
    }

    public function archiver(Transport|AutorisationCoupe $d): void
    {
        $d->loadMissing('type');
        // Brouillon d'un acte établi : rien à archiver. Un ancien document repris sans numéro garde, lui, son JSON
        if ($d->numero_seq === null && ($d->source->value === 'application' || ! $d->annee)) {
            return;
        }
        // Un document importé garde son fichier d'origine : seul le JSON est écrit
        $pdf = null;
        if ($d->source->value === 'application') {
            $pdf = $this->pdfContenu($d);
            if (! $d->sha256_pdf) {
                $d->sha256_pdf = hash('sha256', $pdf);
            }
        }
        $base = $this->cheminBase($d);
        if ($pdf !== null) {
            $this->deposer($d, 'pdf', "$base.pdf", $pdf);
            $d->chemin_archive = "$base.pdf";
            $d->saveQuietly();
            if (Parametre::valeur('archive_docx')) {
                $this->deposer($d, 'docx', "$base.docx", $this->documents->docx($d));
            }
        }
        $this->ecrireJson($d, "$base.json");
    }

    /**
     * Après un changement de numéro : les fichiers de l'acte nommés d'après l'ancien nom (<base>.docx, .pdf, .json)
     * prennent le nouveau, dans le même dossier ; le JSON est réécrit.
     */
    public function renommer(Transport|AutorisationCoupe $d, string $ancienneBase): void
    {
        $disque = $this->disque();
        $nouvelleBase = (dirname($ancienneBase) === '.' ? '' : dirname($ancienneBase).'/').$this->nomBase($d);
        if ($nouvelleBase === $ancienneBase) {
            return;
        }
        foreach (FichierArchive::where('objet_type', $d->getMorphClass())->where('objet_id', $d->getKey())->get() as $f) {
            if (! str_starts_with($f->chemin, $ancienneBase.'.')) {
                continue;
            }
            $cible = $nouvelleBase.substr($f->chemin, strlen($ancienneBase));
            if ($disque->exists($f->chemin)) {
                $disque->move($f->chemin, $cible);
            }
            $f->update(['chemin' => $cible]);
        }
        if ($d->chemin_archive && str_starts_with($d->chemin_archive, $ancienneBase.'.')) {
            $d->forceFill(['chemin_archive' => $nouvelleBase.substr($d->chemin_archive, strlen($ancienneBase))])->saveQuietly();
        }
        $this->ecrireJson($d, "$nouvelleBase.json");
    }

    public function ecrireJson(Transport|AutorisationCoupe $d, ?string $chemin = null): void
    {
        $chemin ??= $this->cheminBase($d).'.json';
        $this->deposer($d, 'json', $chemin, json_encode($this->json($d), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function deposer(Model $objet, string $nature, string $chemin, string $contenu): FichierArchive
    {
        $this->disque()->put($chemin, $contenu);

        return FichierArchive::updateOrCreate(
            ['objet_type' => $objet->getMorphClass(), 'objet_id' => $objet->getKey(), 'nature' => $nature, 'chemin' => $chemin],
            ['sha256' => hash('sha256', $contenu), 'taille' => strlen($contenu)]);
    }

    /** Pièce jointe (scan d'autorisation ou de quittance). */
    public function joindre(Model $objet, UploadedFile $fichier, string $dossier, string $nature = 'piece_jointe'): FichierArchive
    {
        $nom = Str::slug(pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'piece';
        $chemin = "$dossier/pieces/$nom-".Str::lower(Str::random(6)).'.'.strtolower($fichier->getClientOriginalExtension());

        return $this->deposer($objet, $nature, $chemin, $fichier->getContent());
    }

    /** Contenu du fichier JSON associé à chaque PDF. */
    public function json(Transport|AutorisationCoupe $d): array
    {
        $d->loadMissing('type', 'signataire');
        $commun = [
            'schema' => 1, 'uuid' => $d->uuid, 'type' => $d->type->code, 'annee' => $d->annee,
            'numero' => str_pad((string) $d->numero_seq, $d->type->longueur_numero, '0', STR_PAD_LEFT),
            'numero_complet' => $d->numero_complet,
            'statut' => $d->trashed() ? 'supprime' : ($d->statut === StatutDossier::Annule ? 'annule' : 'valide'),
            'dossier_valide' => $d->dossier_valide,
            'source' => $d->source->value, 'poste' => $d->poste_id,
            'date_signature' => $d->date_signature?->toDateString(),
            'date_expiration' => $d->date_expiration?->toDateString(),
        ];
        if ($d->statut === StatutDossier::Annule) {
            $commun['annulation'] = ['motif' => $d->motif_annulation, 'date' => $d->annule_le?->toDateString()];
        }

        return $commun + ($d instanceof Transport ? $this->jsonTransport($d) : $this->jsonCoupe($d))
            + ['sha256_pdf' => $d->sha256_pdf];
    }

    private function jsonTransport(Transport $t): array
    {
        $t->loadMissing('dossierSource', 'quittance', 'operateur', 'lignes.produit');
        $s = $t->dossierSource;

        return [
            'importation' => $s ? ['reference' => $s->reference, 'date' => $s->date_autorisation->toDateString(),
                'provenance' => $s->provenance, 'nature' => $s->nature_source->value] : null,
            'quittance' => $t->quittance ? ['numero' => $t->quittance->numero, 'date' => $t->quittance->date_quittance->toDateString()] : null,
            'operateur' => $t->operateur?->raison_sociale,
            'itineraire' => array_values(array_filter(array_map('trim', preg_split('/\s*(,|–|—| - )\s*/u', (string) $t->itineraire_texte)))),
            'vehicule' => $t->vehicule,
            'lignes' => $t->lignes->where('quantite', '>', 0)->sortBy('produit.ordre_phrase')
                ->map(fn ($l) => ['produit' => $l->produit->code, 'quantite' => $l->quantite])->values()->all(),
            // Quantités autorisées par produit : reconstituent le quota à la consolidation
            'autorisations' => $t->lignes->whereNotNull('total_autorise')->mapWithKeys(fn ($l) => [$l->produit->code => $l->total_autorise])->all(),
            'anterieur' => $t->dossierSource?->lignes()->with('produit')->where('quantite_anterieure', '>', 0)->get()
                ->mapWithKeys(fn ($l) => [$l->produit->code => $l->quantite_anterieure])->all() ?? [],
            'totaux' => ['total' => (int) $t->lignes->sum('total_autorise'), 'deja_transporte' => (int) $t->lignes->sum('deja_transporte'),
                'acquitte' => (int) $t->lignes->sum('quantite'), 'restant' => (int) $t->lignes->sum('restant')],
        ];
    }

    private function jsonCoupe(AutorisationCoupe $a): array
    {
        $a->loadMissing('beneficiaire', 'essences.essence', 'references', 'origine');

        return [
            'beneficiaire' => $a->beneficiaire?->raison_sociale,
            'nb_pieds' => $a->nb_pieds, 'volume_m3' => (float) $a->volume_m3, 'superficie_ha' => (float) $a->superficie_ha,
            'lieu' => $a->only(['lieu_dit', 'commune', 'prefecture', 'region']),
            'essences' => $a->essences->map(fn ($l) => $l->essence->nom_scientifique)->all(),
            'references' => $a->references->map(fn ($r) => ['nature' => $r->nature->value, 'numero' => $r->numero,
                'date' => $r->date_reference?->toDateString()])->all(),
            'origine' => $a->origine?->numero_complet,
        ];
    }
}
