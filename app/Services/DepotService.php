<?php

namespace App\Services;

use App\Enums\{SourceDonnee, StatutDossier, StatutEntrant};
use App\Exceptions\RegleMetier;
use App\Models\{AutorisationSource, DocumentEntrant, FichierArchive, Parametre, Signataire, Transport, TypeAutorisation, User};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Boîte de dépôt des smartphones : dossier _A_TRAITER/<Agent>/ du disque d'archive (RG14, RG15). */
class DepotService
{
    public const DOSSIER = '_A_TRAITER';

    public const REJETES = '_REJETES';

    private const FORMATS = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png']];

    public function __construct(private ArchiveService $archive, private NumerotationService $numerotation,
        private QuotaService $quota, private TransportService $transports, private QuittanceService $quittances) {}

    /** Enregistre les nouveaux fichiers ; renvoie le nombre de documents ajoutés. */
    public function scanner(): int
    {
        $disque = $this->archive->disque();
        $max = (int) Parametre::valeur('depot_taille_max_mo', 15) * 1048576;
        $ajoutes = 0;
        foreach ($disque->allFiles(self::DOSSIER) as $chemin) {
            $nom = basename($chemin);
            if (str_starts_with($nom, '.') || str_ends_with($nom, '.tmp') || $nom === 'desktop.ini'
                || DocumentEntrant::where('chemin_source', $chemin)->whereIn('statut', ['nouveau', 'en_traitement', 'doublon'])->exists()) {
                continue;
            }
            $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
            $taille = $disque->size($chemin);
            $motif = null;
            $contenu = '';
            if (! isset(self::FORMATS[$ext])) {
                $motif = 'Format non accepté (PDF, JPG ou PNG).';
            } elseif ($taille > $max) {
                $motif = 'Fichier trop volumineux.';
            } else {
                $contenu = $disque->get($chemin);
                if (! in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($contenu), self::FORMATS[$ext], true)) {
                    $motif = 'Le contenu ne correspond pas à l’extension.';
                }
            }
            $sha = $contenu !== '' ? hash('sha256', $contenu) : hash('sha256', $chemin.$taille);
            $doublon = ! $motif && (FichierArchive::where('sha256', $sha)->exists()
                || DocumentEntrant::where('sha256', $sha)->where('statut', '!=', 'rejete')->exists());
            $sous = explode('/', $chemin);
            $doc = DocumentEntrant::create([
                'nom_fichier' => $nom, 'extension' => mb_substr($ext, 0, 10), 'chemin_source' => $chemin,
                'deposant' => count($sous) > 2 ? $sous[1] : null, 'sha256' => $sha, 'taille' => $taille,
                'depose_le' => Carbon::createFromTimestamp($disque->lastModified($chemin), config('app.timezone')),
                'statut' => $motif ? StatutEntrant::Rejete : ($doublon ? StatutEntrant::Doublon : StatutEntrant::Nouveau),
                'motif_rejet' => $motif,
            ]);
            if ($motif) {
                $this->deplacer($doc, self::REJETES.'/'.$doc->id.'-'.$nom);
            }
            $ajoutes++;
        }
        Parametre::definir('tache.depot', now()->toDateTimeString(), 'taches');

        return $ajoutes;
    }

    public function ouvrir(DocumentEntrant $doc): void
    {
        if ($doc->statut === StatutEntrant::Nouveau) {
            $doc->update(['statut' => StatutEntrant::EnTraitement]);
        }
    }

    /** Rattachement comme pièce jointe à une importation ou à un transport. */
    public function joindre(DocumentEntrant $doc, AutorisationSource|Transport $cible, User $user): void
    {
        $this->exigerTraitable($doc);
        $type = $cible->type;
        $annee = $cible instanceof Transport ? ($cible->annee ?: $cible->created_at->year) : $cible->date_autorisation->year;
        $chemin = $this->archive->dossierRelatif($type, $annee)."/pieces/{$doc->uuid}.{$doc->extension}";
        $this->ranger($doc, $chemin, $cible, 'piece_jointe');
        $this->clore($doc, $user, 'piece_jointe', $cible, $type->id);
    }

    /** Régularisation d'une autorisation déjà numérotée (RG15). */
    public function regulariser(DocumentEntrant $doc, array $data, User $user): Transport
    {
        $this->exigerTraitable($doc);
        $source = AutorisationSource::with('type')->findOrFail($data['autorisation_importation_id']);
        $type = $source->type;
        if (! $user->peutVoirType($type->id)) {
            throw new RegleMetier('Ce type ne fait pas partie de votre portée.');
        }
        $date = Carbon::parse($data['date_signature']);
        $numero = (int) $data['numero'];

        return DB::transaction(function () use ($doc, $data, $user, $source, $type, $date, $numero) {
            AutorisationSource::whereKey($source->id)->lockForUpdate()->first();
            $complet = $this->numerotation->formater($type, $numero);
            if (Transport::withTrashed()->where('annee', $date->year)->where('numero_complet', $complet)->exists()) {
                throw new RegleMetier("Le numéro {$complet} existe déjà pour {$date->year}.");
            }
            $quittanceId = $data['quittance_id'] ?? null;
            if (! empty($data['quittance_numero'])) {
                $quittanceId = $this->quittances->creer($source, ['numero' => $data['quittance_numero'], 'date_quittance' => $data['quittance_date']])->id;
            }
            $quantites = array_filter(array_map('intval', $data['quantites'] ?? []));
            if (! $quantites) {
                throw new RegleMetier('Saisissez au moins une quantité.');
            }
            if ($erreurs = $this->quota->depassements($source, $quantites)) {
                throw RegleMetier::liste($erreurs);
            }
            $signataire = Signataire::enVigueur($date);
            $t = Transport::create([
                'type_transport_id' => $type->id, 'autorisation_importation_id' => $source->id, 'quittance_id' => $quittanceId,
                'operateur_id' => $source->operateur_id, 'itineraire_texte' => $data['itineraire_texte'] ?? null,
                'annee' => $date->year, 'numero_seq' => $numero, 'numero_complet' => $complet, 'statut' => StatutDossier::Valide,
                'date_signature' => $date, 'date_expiration' => $type->validite_jours ? $date->copy()->addDays($type->validite_jours) : null,
                'signataire_id' => $signataire?->id, 'valide_par' => $user->id, 'valide_le' => now(),
                'source' => SourceDonnee::Regularise, 'verifie' => true, 'created_by' => $user->id,
            ]);
            foreach ($quantites as $produitId => $q) {
                $t->lignes()->create(['produit_id' => $produitId, 'quantite' => $q]);
            }
            $this->transports->figer($t->setRelation('dossierSource', $source));
            $this->numerotation->positionner($type, $date->year, $numero);
            $this->quota->majStatut($source);

            $chemin = $this->archive->cheminBase($t->setRelation('type', $type)).'.'.$doc->extension;
            $this->ranger($doc, $chemin, $t, $doc->extension === 'pdf' ? 'pdf' : 'scan');
            $t->forceFill(['chemin_archive' => $chemin, 'sha256_pdf' => $doc->extension === 'pdf' ? $doc->sha256 : null])->save();
            $this->archive->ecrireJson($t->fresh());
            $this->clore($doc, $user, 'regularisation', $t, $type->id);
            AuditService::noter('regularisation', $t, null, ['numero' => $complet]);

            return $t;
        });
    }

    public function rejeter(DocumentEntrant $doc, string $motif, User $user, StatutEntrant $statut = StatutEntrant::Rejete): void
    {
        $this->exigerTraitable($doc);
        $this->deplacer($doc, self::REJETES."/{$doc->id}-{$doc->nom_fichier}");
        $doc->update(['statut' => $statut, 'motif_rejet' => $motif, 'traite_par' => $user->id, 'traite_le' => now()]);
    }

    private function exigerTraitable(DocumentEntrant $doc): void
    {
        if (in_array($doc->statut, [StatutEntrant::Valide, StatutEntrant::Rejete], true) || $doc->traite_le) {
            throw new RegleMetier('Ce document a déjà été traité.');
        }
        if (! $this->archive->disque()->exists($doc->chemin_source)) {
            throw new RegleMetier('Le fichier n’est plus dans la boîte de dépôt.');
        }
    }

    private function ranger(DocumentEntrant $doc, string $chemin, $objet, string $nature): void
    {
        $this->deplacer($doc, $chemin);
        FichierArchive::updateOrCreate(
            ['objet_type' => $objet->getMorphClass(), 'objet_id' => $objet->getKey(), 'nature' => $nature, 'chemin' => $chemin],
            ['sha256' => $doc->sha256, 'taille' => $doc->taille]);
    }

    private function deplacer(DocumentEntrant $doc, string $vers): void
    {
        $disque = $this->archive->disque();
        if ($disque->exists($vers)) {
            throw new RegleMetier('Un fichier existe déjà à l’emplacement de rangement.');
        }
        $disque->move($doc->chemin_source, $vers);
        $doc->update(['chemin_source' => $vers]);
    }

    private function clore(DocumentEntrant $doc, User $user, string $cas, $objet, int $typeId): void
    {
        $doc->update(['statut' => StatutEntrant::Valide, 'cas' => $cas, 'objet_type' => $objet->getMorphClass(), 'objet_id' => $objet->getKey(),
            'type_transport_id' => $typeId, 'traite_par' => $user->id, 'traite_le' => now()]);
    }
}
