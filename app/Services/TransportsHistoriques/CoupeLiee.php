<?php

namespace App\Services\TransportsHistoriques;

use App\Models\{AutorisationCoupe, TransportHistorique, User};
use Illuminate\Support\Str;

/**
 * Autorisation de coupe citée par un acte de transport du Drive. Les actes de coupe de la base ne portent pas de
 * numéro : la coupe n'est reconnue que si un seul acte de coupe a été signé à la date citée pour le même bénéficiaire
 * (mots du nom en commun). Sinon, rien n'est rattaché : on indique seulement les actes de coupe signés ce jour-là.
 */
class CoupeLiee
{
    private const MOTS_VIDES = ['monsieur', 'madame', 'mademoiselle', 'etablissements', 'etablissement', 'ets', 'societe', 'sarl', 'les', 'des', 'et', 'pour', 'sous', 'couvert'];

    /** @return list<array{numero: ?string, date: ?string, coupe: ?AutorisationCoupe, citee: ?\App\Models\AutorisationCitee, ecart_jours: ?int, ecarts: list<string>, meme_jour: int, lien: ?string}> */
    public function pour(TransportHistorique $acte, User $user): array
    {
        $mots = $this->mots($acte->beneficiaire);

        return collect($acte->pieces ?? [])->filter(fn ($p) => ($p['nature'] ?? null) === 'coupe')->map(function ($p) use ($acte, $mots, $user) {
            $date = $p['date'] ?? null;
            $candidats = $date ? AutorisationCoupe::dansPortee($user)->whereDate('date_signature', $date)->with('beneficiaire', 'type')->get() : collect();
            $memes = $mots ? $candidats->filter(fn ($c) => $this->correspond($mots, $this->mots($c->beneficiaire?->raison_sociale))) : collect();
            // Autorisation citée reconstituée (quota) : son acte de coupe rattaché (date proche, même bénéficiaire) prime
            $cle = AutorisationsCiteesService::cle('coupe', $p['numero'] ?? null, $date, $acte->beneficiaire);
            $citee = $cle ? \App\Models\AutorisationCitee::where('cle', $cle)->first() : null;

            $coupe = $citee?->autorisation_coupe_id ? AutorisationCoupe::dansPortee($user)->with('beneficiaire', 'type')->find($citee->autorisation_coupe_id)
                : ($memes->count() === 1 ? $memes->first() : null);
            $coupe?->load('essences.essence', 'origine', 'createur', 'validateur', 'annulateur', 'references');

            return [
                'numero' => $p['numero'] ?? null, 'date' => $date, 'coupe' => $coupe, 'citee' => $citee,
                'ecart_jours' => $citee?->autorisation_coupe_id === $coupe?->id ? $citee?->ecart_jours : 0,
                'ecarts' => $coupe ? $this->ecarts($acte, $coupe) : [],
                'meme_jour' => $candidats->count(),
                'lien' => $candidats->isNotEmpty() ? route('coupes.index', ['du' => $date, 'au' => $date]) : null,
            ];
        })->values()->all();
    }

    /** Ce qui, dans l'acte de transport, ne concorde pas avec l'acte de coupe reconnu : à vérifier. */
    private function ecarts(TransportHistorique $acte, AutorisationCoupe $coupe): array
    {
        $ecarts = [];
        if ($acte->prefecture_id && $coupe->prefecture_id && $acte->prefecture_id !== $coupe->prefecture_id) {
            $ecarts[] = 'préfecture différente (transport : '.$acte->prefecture.', coupe : '.$coupe->prefecture.')';
        }
        // Nature de la coupe citée dans le texte (« coupe rase », « coupe d'éclaircie »…) et type de l'acte de coupe
        $texte = Str::lower(Str::ascii((string) $acte->objet));
        $type = Str::lower(Str::ascii((string) $coupe->type?->libelle));
        foreach (['rase', 'eclaircie', 'selective', 'sanitaire', 'recuperation', 'degagement'] as $nature) {
            if (preg_match('/coupe\s+(?:\w+\s+){0,2}'.$nature.'/', $texte) && ! str_contains($type, $nature)) {
                $ecarts[] = 'nature de la coupe : « '.$nature.' » dans le transport, « '.$coupe->type?->libelle.' » dans l’acte de coupe';
                break;
            }
        }

        return $ecarts;
    }

    private function mots(?string $nom): array
    {
        return self::motsDuNom($nom);
    }

    /** Mots significatifs d'un nom (trois lettres au moins, sans civilité ni forme de société). */
    public static function motsDuNom(?string $nom): array
    {
        preg_match_all('/[a-z]{3,}/', Str::lower(Str::ascii((string) $nom)), $m);

        return array_values(array_diff(array_unique($m[0]), self::MOTS_VIDES));
    }

    /** Deux mots en commun (ou tous ceux du nom le plus court s'il n'en a qu'un). */
    private function correspond(array $a, array $b): bool
    {
        return self::correspondent($a, $b);
    }

    /** Deux mots en commun (ou tous ceux du nom le plus court s'il n'en a qu'un). */
    public static function correspondent(array $a, array $b): bool
    {
        $communs = count(array_intersect($a, $b));

        return $communs > 0 && $communs >= min(2, count($a), count($b));
    }
}
