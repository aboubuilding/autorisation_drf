<?php

namespace App\Services;

use App\Models\{CompteurNumero, TypeAutorisation};
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Numérotation transactionnelle (RG01, RG02). Un compteur par série et par année :
 * sa ligne est portée par le premier type de la série (les modèles 3 et 4 partagent la leur).
 */
class NumerotationService
{
    /** Attribue le numéro suivant au dossier. À appeler dans la transaction de validation. */
    public function attribuer(Model $dossier, CarbonInterface $date): void
    {
        $type = $dossier->type;
        $compteur = $this->verrouiller($type, $date->year);
        $compteur->update(['dernier_numero' => $compteur->dernier_numero + 1]);

        $dossier->annee = $date->year;
        $dossier->numero_seq = $compteur->dernier_numero;
        $dossier->numero_complet = $this->formater($type, $compteur->dernier_numero);
    }

    /** Numéro proposé à la saisie : le suivant du compteur, sans le réserver. */
    public function proposer(TypeAutorisation $type, int $annee): int
    {
        return (int) CompteurNumero::where(['type_transport_id' => $this->porteur($type)->id,
            'annee' => $type->remise_zero_annuelle ? $annee : 0])->value('dernier_numero') + 1;
    }

    /** RG15 : le compteur est porté à la plus grande valeur entre le courant et le numéro saisi. */
    public function positionner(TypeAutorisation $type, int $annee, int $numero): void
    {
        DB::transaction(function () use ($type, $annee, $numero) {
            $compteur = $this->verrouiller($type, $annee);
            if ($numero > $compteur->dernier_numero) {
                $compteur->update(['dernier_numero' => $numero]);
            }
        }, 5);
    }

    public function formater(TypeAutorisation $type, int $numero): string
    {
        $seq = str_pad((string) $numero, $type->longueur_numero, '0', STR_PAD_LEFT);
        $suffixe = trim($type->suffixe_numero);

        return $seq.(str_starts_with($suffixe, '/') ? '' : ' ').$suffixe;
    }

    public function porteur(TypeAutorisation $type): TypeAutorisation
    {
        return TypeAutorisation::where('serie_numero', $type->serie_numero)->orderBy('id')->first() ?? $type;
    }

    private function verrouiller(TypeAutorisation $type, int $annee): CompteurNumero
    {
        $cle = ['type_transport_id' => $this->porteur($type)->id, 'annee' => $type->remise_zero_annuelle ? $annee : 0];

        // ON DUPLICATE KEY UPDATE pose directement un verrou exclusif (pas d'interblocage)
        DB::table('compteurs_numero')->upsert([$cle + ['dernier_numero' => 0, 'created_at' => now(), 'updated_at' => now()]],
            ['type_transport_id', 'annee'], ['updated_at']);

        return CompteurNumero::where($cle)->lockForUpdate()->firstOrFail();
    }
}
