<?php

namespace App\Services\Reprise;

use App\Models\{Operateur, Produit, TypeAutorisation};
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

        if ($type) {
            $suffixe = str_replace('\/', '\s*\/\s*', preg_quote(trim($type->suffixe_numero), '/'));
            if (preg_match('/(\d{1,6})\s*\/?\s*'.ltrim($suffixe, '\s*\/').'/iu', $texte, $m)) {
                $d['numero'] = (int) $m[1];
            }
        }
        if (! $d['numero'] && preg_match('/^.{0,80}?N\s*[°o]\s*[:.]?\s*(\d{1,6})/imu', $texte, $m)) {
            $d['numero'] = (int) $m[1];
        }
        // La date de signature est la dernière précédée de « , le »
        if (preg_match_all('/,\s*le\s+'.self::DATE.'/u', $texte, $m)) {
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
            if (preg_match('/\((\d+)\)\s*pieds?/iu', $texte, $m) || preg_match('/(\d+)\s+pieds?/iu', $texte, $m)) {
                $d['nb_pieds'] = (int) $m[1];
            }
        } else {
            $this->quantites($lu['paragraphes'], $d);
        }

        return $d;
    }

    private function type(string $texte, ?int $probable): ?TypeAutorisation
    {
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

        return null;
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
