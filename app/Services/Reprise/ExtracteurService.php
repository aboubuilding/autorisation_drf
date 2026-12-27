<?php

namespace App\Services\Reprise;

use App\Models\{Essence, Operateur, Produit, TypeAutorisation};
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Extrait les champs d'un ancien document à partir de son texte. */
class ExtracteurService
{
    private const MOIS = ['janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7,
        'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12];

    private const DATE = '(\d{1,2}(?:er)?\s+[a-zéûA-ZÉÛ]{3,9}\s+\d{4}|\d{1,2}\/\d{1,2}\/\d{4})';

    public function extraire(array $lu, ?int $typeProbable = null): array
    {
        $texte = $lu['texte'];
        $type = $this->type($texte, $typeProbable);
        $d = ['type_id' => $type?->id, 'numero' => null, 'date_signature' => null, 'operateur' => null, 'reference' => null,
            'date_importation' => null, 'quittance' => null, 'date_quittance' => null, 'itineraire' => null, 'beneficiaire' => null,
            'nb_pieds' => null, 'total_lu' => null, 'lignes' => [], 'autorisees' => [], 'deja_lu' => null];

        // Le numéro n'est lu que sur la ligne du document : un numéro cité dans un « Vu » ne compte pas,
        // et « N°______ » (numéro porté à la main après impression) reste vide
        if ($type) {
            $suffixe = str_replace('\/', '\s*\/\s*', preg_quote(trim($type->suffixe_numero), '/'));
            if (preg_match('/^\s*(?:N\s*[°o]\s*[:.]?\s*)?(\d{1,6})\s*\/?\s*'.ltrim($suffixe, '\s*\/').'/imu', $texte, $m)) {
                $d['numero'] = (int) $m[1];
            }
        }
        if (! $d['numero'] && preg_match('/^\s*N\s*[°o]\s*[:.]?\s*(\d{1,6})(?![\d\-])/imu', $texte, $m)) {
            $d['numero'] = (int) $m[1];
        }
        // La date de signature est la dernière précédée de « , le »
        if (preg_match_all('/,\s*le\s+'.self::DATE.'/iu', $texte, $m)) {
            $d['date_signature'] = $this->date(end($m[1]));
        }
        if (preg_match('/importation\s+(?:N\s*[°o]\.?\s*)?([^\s,;]+(?:\s*\/\s*[^\s,;]+)*)\s+du\s+'.self::DATE.'/iu', $texte, $m)) {
            [$d['reference'], $d['date_importation']] = [trim($m[1]), $this->date($m[2])];
        }
        if (preg_match('/quittance\s+(?:N\s*[°o]\.?\s*)?([\w\/\-]+)\s+du\s+'.self::DATE.'/iu', $texte, $m)) {
            [$d['quittance'], $d['date_quittance']] = [$m[1], $this->date($m[2])];
        }
        if (preg_match('/Itin[ée]raire\s*(?:à suivre)?\s*:\s*(.+)/iu', $texte, $m)) {
            $d['itineraire'] = trim($m[1], " .\t");
        }
        $d['operateur'] = $this->operateur($texte);
        if ($type?->famille->value === 'coupe') {
            $d['beneficiaire'] = $d['operateur'];
            // Les milliers peuvent être séparés par une espace : « (11 755) pieds »
            if (preg_match('/\((\d[\d\s.\x{00A0}\x{202F}]*)\)\s*pieds?/iu', $texte, $m) || preg_match('/(\d+)\s+pieds?/iu', $texte, $m)) {
                $d['nb_pieds'] = (int) preg_replace('/\D/u', '', $m[1]);
            }
            $d = array_merge($d, $this->coupe($lu['paragraphes'], $texte));
        } else {
            $this->quantites($lu['paragraphes'], $d);
        }

        return $d;
    }

    /**
     * Type d'acte de coupe d'après le titre du document (« AUTORISATION DE COUPE RASE », « RENOUVELLEMENT
     * D'AUTORISATION DE DÉGAGEMENT »…), quand le type correspondant existe dans les référentiels.
     */
    private function typeParTitre(string $texte): ?TypeAutorisation
    {
        $titre = null;
        foreach (array_slice(preg_split('/\R/u', $texte), 0, 40) as $ligne) {
            $l = $this->normaliser(str_replace('’', "'", $ligne));
            if (preg_match('/^(autorisation|renouvellement)\b/', $l)) {
                $titre = $l;
                break;
            }
        }
        if ($titre === null) {
            return null;
        }
        $renouvellement = str_starts_with($titre, 'renouvellement');
        $t = preg_replace("/^renouvellement (d'|de l')autorisation (de |d')?/", '', $titre);
        $t = preg_replace("/^autorisation (de |d')?/", '', $t);
        $code = match (true) {
            str_starts_with($t, 'transport'), str_starts_with($t, 'enlevement') => null,
            str_starts_with($t, 'coupe rase') => 'COUPE_RASE',
            (bool) preg_match("/^coupe d'ec(l|a)/", $t) => 'COUPE_ECLAIRCIE',
            str_starts_with($t, 'coupe selective'), str_starts_with($t, 'selective') => 'COUPE_SELECTIVE',
            str_starts_with($t, 'degagement') => $renouvellement ? 'RENOUVELLEMENT_DEGAGEMENT' : 'DEGAGEMENT',
            str_starts_with($t, 'defrichement') => 'DEFRICHEMENT',
            str_starts_with($t, 'abattage') => 'ABATTAGE',
            default => null,
        };

        return $code ? TypeAutorisation::where('code', $code)->first() : null;
    }

    private function type(string $texte, ?int $probable): ?TypeAutorisation
    {
        if ($parTitre = $this->typeParTitre($texte)) {
            return $parTitre;
        }
        $debut = $this->normaliser(mb_substr($texte, 0, 800));
        $meilleur = null;
        $score = 0;
        foreach (TypeAutorisation::orderBy('id')->get() as $type) {
            $mots = array_filter(explode(' ', $this->normaliser((string) $type->champ('titre', $type->libelle))), fn ($m) => strlen($m) > 3);
            if (! $mots) {
                continue;
            }
            $s = count(array_filter($mots, fn ($m) => str_contains($debut, rtrim($m, 's')))) / count($mots);
            if (str_contains($this->normaliser($texte), $this->normaliser($type->suffixe_numero))) {
                $s += 0.5;
            }
            if ($probable === $type->id) {
                $s += 0.2;
            }
            if ($s > $score) {
                [$meilleur, $score] = [$type, $s];
            }
        }

        if (str_contains($debut, 'coupe rase') && ! str_contains($this->normaliser((string) $meilleur?->champ('titre', $meilleur->libelle)), 'coupe rase')) {
            return null;
        }

        return $score >= 0.5 ? $meilleur : TypeAutorisation::find($probable);
    }

    /** Opérateur connu cité dans le texte, sinon formule « au profit de ». */
    private function operateur(string $texte): ?string
    {
        $norme = $this->normaliser($texte);
        $connu = Operateur::pluck('raison_sociale')->filter(fn ($n) => str_contains($norme, $this->normaliser($n)))
            ->sortByDesc(fn ($n) => mb_strlen($n))->first();
        if ($connu) {
            return $connu;
        }
        if (preg_match('/(?:au profit de|accordée? à|délivrée? à|bénéficiaire\s*:|autorisée? à)\s*(?:l[’\']\s*)?(?:établissement|entreprise|société|Ets|Monsieur|Madame|M\.|Mme)?\s*:?\s*([^,;.\n(]{3,80})/iu', $texte, $m)) {
            return trim($m[1], ' «»"');
        }

        // « … est accordée au Général X. », « aux Messieurs X et Y. » : le nom clôt la phrase
        if (preg_match('/\best\s+accord[ée]+s?\s+(?:à|au|aux)\s+(?:l[’\']\s*)?(?:Messieurs|Mesdames|Monsieur|Madame)?\s*([^\r\n]{3,150}?)(?:,\s*(?:repr[ée]sent|demeurant)|\.?\s*$)/imu', $texte, $m)) {
            return trim($m[1], ' «»".');
        }

        return null;
    }

    /** Parties variables d'un acte de coupe : arbres, lieu, identité du bénéficiaire, références « Vu ». */
    private function coupe(array $paragraphes, string $texte): array
    {
        $lire = fn (string $motif, string $zone) => preg_match($motif, $zone, $m) ? trim($m[1], " .,;:\t") : null;
        $nombre = fn (?string $n) => $n === null ? null : (float) str_replace([' ', ','], ['', '.'], $n);
        // L'article qui accorde l'autorisation porte les quantités et le lieu
        $article = collect($paragraphes)->first(fn ($p) => preg_match('/\bpieds?\b/iu', $p) && preg_match('/volume|superficie|accord/iu', $p)) ?? $texte;
        $demande = collect($paragraphes)->first(fn ($p) => preg_match('/^Vu la demande/iu', $p)) ?? '';

        $d = [
            'volume_m3' => $nombre($lire('/volume[^()]*\(\s*([\d ]+(?:,\d+)?)\s*\)\s*m/iu', $article)),
            'superficie_ha' => $nombre($lire('/superficie[^()]*\(\s*(\d+(?:,\d+)?)\s*\)\s*ha/iu', $article)),
            'lieu_dit' => $lire('/lieu[- ]dit\s+([^,]+)/iu', $article),
            'commune' => $lire('/commune\s+(?:de\s+|d[’\'])?([^,]+)/iu', $article),
            'prefecture' => $lire('/pr[ée]fecture\s+(?:de\s+|du\s+|d[’\'])?([^,]+)/iu', $article),
            'region' => $lire('/r[ée]gion\s+(?:de\s+la\s+|des\s+|de\s+)?([^,;)\r\n]+?)(?=\s+est\s+accord|[,;).\r\n]|$)/iu', $article),
            'localite' => $lire('/se trouvant\s+[àa]\s+(.+?)(?:\s+au lieu[- ]dit|,)/iu', $article),
            'qualite' => $lire('/\bpar\s+(?:Monsieur|Madame)\s+[^,]+,\s*([^,;]+?),?\s+demeurant/iu', $demande),
            'domicile' => $lire('/demeurant\s+[àa]\s+([^,;]+)/iu', $demande),
            'sous_couvert' => $lire('/s\/c\s+([^,;]+)/iu', $demande),
            'telephone' => $lire('/c[ée]l\.?\s*:?\s*([\d][\d \/]{6,}\d)/iu', $demande),
            'essence_id' => null, 'references' => [],
        ];
        $norme = $this->normaliser($article);
        $d['essence_id'] = Essence::all()->first(fn ($e) => str_contains($norme, $this->normaliser($e->nom_commun)))?->id;

        foreach ($paragraphes as $p) {
            if (! preg_match('/^Vu\s+(?:la|le|l[’\'])\s*(demande|attestation|proc[èe]s-verbal|fiche|constat|confirmation)/iu', $p, $m)) {
                continue;
            }
            $nature = match (substr($this->normaliser($m[1]), 0, 5)) {
                'deman' => 'demande', 'attes' => 'attestation_plantation', 'proce' => 'proces_verbal',
                'fiche' => 'fiche_etude_sylvicole', 'const' => 'constat', default => 'confirmation_constat',
            };
            // La date de la demande suit « en date du » ; son numéro est celui d'un acte antérieur
            $date = $lire('/en date du\s+'.self::DATE.'/iu', $p) ?? $lire('/\bdu\s+'.self::DATE.'/iu', $p);
            // Le numéro propre à l'acte est le dernier cité : les précédents renvoient à un acte antérieur
            preg_match_all('/N\s*°\s*([^\s,;]+)/u', $p, $numeros);
            $d['references'][] = ['nature' => $nature, 'numero' => $nature === 'demande' || ! $numeros[1] ? null : end($numeros[1]),
                'date_reference' => $this->date($date)];
        }

        return $d;
    }

    private function quantites(array $paragraphes, array &$d): void
    {
        $produits = Produit::all();
        $chercher = function (string $zone, bool $parentheses) use ($produits) {
            $zone = $this->normaliser($zone);
            $trouves = [];
            // Les désignations les plus longues d'abord, retirées du texte après lecture
            foreach ($produits->sortByDesc(fn ($p) => strlen($p->designation_longue)) as $p) {
                foreach ([$p->designation_longue, $p->libelle_court] as $nom) {
                    $nom = preg_quote($this->normaliser($nom), '/');
                    $motif = $parentheses ? "/\\(\\s*(\\d+)\\s*\\)\\s*(?:de\\s+)?$nom/" : "/(\\d+)\\s*\\)?\\s*$nom/";
                    if (preg_match($motif, $zone, $m)) {
                        $trouves[$p->code] = (int) $m[1];
                        $zone = str_replace($m[0], ' ', $zone);
                        break;
                    }
                }
            }

            return $trouves;
        };

        foreach ($paragraphes as $p) {
            $n = $this->normaliser($p);
            if (preg_match('/quantite totale/', $n)) {
                $d['autorisees'] = $chercher($p, false);
            } elseif (preg_match('/deja transportee?[^0-9]*(\d+)/', $n, $m)) {
                $d['deja_lu'] = (int) $m[1];
            } elseif (preg_match('/(?:quantite )?(?:acquittee?|a transporter)[^0-9]*(\d+)/', $n, $m)) {
                $d['total_lu'] = (int) $m[1];
                $d['lignes'] = $d['lignes'] ?: $chercher($p, false);
            } elseif (! $d['lignes'] && preg_match('/\(\s*\d+\s*\)/', $p)) {
                $d['lignes'] = $chercher($p, true);
            }
        }
    }

    public function date(?string $texte): ?string
    {
        if (! $texte) {
            return null;
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $texte, $m)) {
            return checkdate($m[2], $m[1], $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
        }
        if (preg_match('/^(\d{1,2})(?:er)?\s+(\S+)\s+(\d{4})$/u', trim($texte), $m)) {
            $mois = self::MOIS[$this->normaliser($m[2])] ?? null;

            return $mois && checkdate($mois, $m[1], $m[3]) ? Carbon::create($m[3], $mois, $m[1])->toDateString() : null;
        }

        return null;
    }

    private function normaliser(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(Str::ascii((string) $s))));
    }
}
