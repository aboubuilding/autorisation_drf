<?php

namespace App\Services\TransportsHistoriques;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Relève les parties variables d'une ancienne autorisation de transport. Un fichier peut contenir plusieurs actes,
 * chacun ouvert par son titre « AUTORISATION … DE TRANSPORT ». Rien n'est déduit : un champ absent reste vide.
 */
class ExtracteurTransport
{
    private const MOIS = ['janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7,
        'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12];

    private const DATE = '(\d{1,2}(?:er)?\s+[a-zéûA-ZÉÛ]{3,9}\s+\d{4}|\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4})';

    /** Familles de produits, de la plus précise à la plus générale. */
    public const FAMILLES = [
        'grumelle' => 'Grumelles', 'grume' => 'Grumes', 'bille' => 'Billes', 'planchette' => 'Planchettes', 'planche' => 'Planches',
        'chevron' => 'Chevrons', 'madrier' => 'Madriers', 'poteau' => 'Poteaux', 'perche' => 'Perches', 'equarri' => 'Équarris',
        'latte' => 'Lattes', 'bastaing' => 'Bastaings', 'traverse' => 'Traverses', 'rondin' => 'Rondins', 'charbon' => 'Charbon de bois',
        'chauffe' => 'Bois de chauffe', 'fagot' => 'Bois de chauffe', 'stere' => 'Bois de chauffe', 'sciage' => 'Sciages', 'tronc' => 'Grumes',
    ];

    private const NATURES = [
        'demande d\'autorisation' => 'demande', 'autorisation de coupe' => 'coupe', 'coupe' => 'coupe', 'importation' => 'importation', 'note de confirmation' => 'confirmation',
        'fiche de constat' => 'constat', 'constat' => 'constat', 'quitus' => 'quitus', 'quittance' => 'quittance', 'facture' => 'facture',
        'proces verbal' => 'proces_verbal', 'proces-verbal' => 'proces_verbal', 'encheres' => 'vente', 'enlevement' => 'enlevement',
        'demande' => 'demande', 'bordereau' => 'bordereau', 'autorisation' => 'autorisation', 'lettre' => 'lettre', 'note' => 'note',
    ];

    /** @return array<int, array> un tableau par acte ; vide si le fichier n'est pas une autorisation de transport */
    public function actes(array $paragraphes): array
    {
        $titres = [];
        foreach ($paragraphes as $i => $p) {
            $n = $this->normaliser($p);
            if (str_starts_with($n, 'autorisation') && str_contains($n, 'transport') && mb_strlen($p) < 120
                && (mb_strtoupper($p) === $p || mb_strlen($p) < 60)) {
                $titres[] = $i;
            }
        }
        if (! $titres) {
            $corps = collect($paragraphes)->search(fn ($p) => preg_match('/autorisation\s+de\s+transport/iu', $p) && preg_match('/accord/iu', $p));
            $titres = $corps === false ? [] : [0];
        }
        $actes = [];
        foreach ($titres as $k => $debut) {
            $fin = $titres[$k + 1] ?? count($paragraphes);
            // Le numéro précède le titre
            $avant = array_slice($paragraphes, max(0, $debut - 3), min(3, $debut));
            $acte = $this->acte(array_slice($paragraphes, $debut, $fin - $debut), $avant);
            if ($acte) {
                $acte['rang'] = count($actes) + 1;
                $actes[] = $acte;
            }
        }

        return $actes;
    }

    private function acte(array $segment, array $avant): ?array
    {
        $corps = collect($segment)->first(fn ($p) => preg_match('/^Une\s+autorisation/iu', $p))
            ?? collect($segment)->first(fn ($p) => preg_match('/transport/iu', $p) && preg_match('/\baccord[ée]+s?\s+(?:à|a|au|aux)\b/iu', $p));
        if (! $corps) {
            return null;
        }
        $texte = implode("\n", $segment);
        $norme = $this->normaliser($texte);

        $titre = $segment[0];
        if (isset($segment[1]) && mb_strlen($segment[1]) < 80 && mb_strtoupper($segment[1]) === $segment[1] && preg_match('/^(DE|DES|D[’\']|EN|POUR)\b/u', $segment[1])) {
            $titre .= ' '.$segment[1];
        }
        [$numero, $serie] = [null, null];
        foreach (array_reverse($avant) as $ligne) {
            if (preg_match('/^N\s*[°o]\s*\.?\s*(.*)$/iu', $ligne, $m)) {
                $reste = trim($m[1]);
                $numero = preg_match('/^[\s_.\-]*(\d{1,6})(?!\d)/u', $reste, $n) ? $n[1] : null;
                $serie = trim(preg_replace('/^[\s_.\-\d]*\/?/u', '', $reste), " _/") ?: null;
                break;
            }
        }
        $date = preg_match_all('/Lom[ée]\s*,?\s*le\s+'.self::DATE.'/iu', $texte, $m) ? $this->date(end($m[1])) : null;

        $produits = $this->produits($corps);
        $pieces = $this->pieces($corps);
        [$civilite, $beneficiaire, $qualite] = $this->beneficiaire($corps);
        $lire = fn (string $motif) => preg_match($motif, $corps, $m) ? $this->nettoyer($m[1]) : null;
        $quantite = fn (string $motif) => preg_match($motif, $norme, $m) ? (int) preg_replace('/\D/', '', $m[1]) : null;
        $nombre = '(\d{1,3}(?:[ .]\d{3})+|\d+)';
        $nbProduits = (int) collect($produits)->where('famille', '!=', 'm3')->sum('quantite');

        $d = [
            'titre' => mb_substr($titre, 0, 255), 'numero' => $numero, 'serie' => $serie ? mb_substr($serie, 0, 60) : null, 'date_signature' => $date,
            'civilite' => $civilite, 'beneficiaire' => $beneficiaire, 'qualite' => $qualite,
            'localite' => $lire('/se\s+trouvant\s+(?:à|a|au|aux|dans|sur)\s+(?:la\s+|le\s+|l[’\']\s*)?([^,;]{2,150}?)(?=\s*[,;]|\s+pr[ée]fecture|\s+r[ée]gion|$)/iu'),
            'prefecture' => $lire('/pr[ée]fecture\s+(?:de\s+la\s+|de\s+l[’\']\s*|de\s+|du\s+|des\s+|d[’\']\s*)?([^,;]{2,100}?)(?=\s*[,;]|\s+est\b|$)/iu'),
            'region' => $this->region($lire('/r[ée]gion\s+(?:de\s+la\s+|des\s+|du\s+|de\s+l[’\']\s*|de\s+)?([^,;]{2,100}?)(?=\s*[,;]|\s+est\b|$)/iu')),
            'itineraire' => collect($segment)->map(fn ($p) => preg_match('/^Itin[ée]raire\s*(?:à\s+suivre)?\s*:?\s*(.+)$/iu', $p, $m) ? mb_substr(trim($m[1], ' .;'), 0, 500) : null)->filter()->first(),
            'regime' => match (true) {
                str_contains($norme, 'exonere') => 'exonere', str_contains($norme, 'peage uniquement') => 'peage',
                (bool) preg_match('/acquitter des taxes|taxes forestieres|redevance/', $norme) => 'taxes', default => null,
            },
            'quantite_totale' => $quantite("/quantite\s+totale\s*:?\s*$nombre/"),
            'quantite_deja' => $quantite("/deja\s+transportees?\s*:?\s*$nombre/"),
            'quantite_transportee' => $quantite("/quantite\s+(?:a\s+transporter|transportees?|acquittees?)\s*:?\s*$nombre/"),
            'quantite_restante' => $quantite("/restantes?\s*(?:a\s+(?:transporter|acquitter))?\s*:?\s*$nombre/"),
            'produits' => $produits, 'nb_produits' => $nbProduits,
            'volume_m3' => ($v = collect($produits)->where('famille', 'm3')->sum('quantite')) ? $v : null,
            'teck' => str_contains($this->normaliser($titre.' '.$corps), 'teck'),
            'pieces' => $pieces,
            // Le paragraphe est gardé pour contrôle, sans les numéros de téléphone
            'objet' => mb_substr(preg_replace('/,?\s*(?:c[ée]l|t[ée]l)[^,;]*?(?:\d[\d\s\/.\-]{5,}\d)(?:\s*\/\s*\d[\d\s.\-]{5,}\d)*/iu', '', $corps), 0, 3000),
        ];
        $d['categorie'] = $this->categorie($pieces, $this->normaliser($corps));
        $d['anomalies'] = array_values(array_filter([
            $beneficiaire ? null : 'Bénéficiaire non lu.',
            $produits ? null : 'Produits non lus.',
            $nbProduits && $d['quantite_transportee'] && $nbProduits !== $d['quantite_transportee'] ? 'La somme des produits diffère de la quantité transportée.' : null,
        ]));
        $d['statut'] = $beneficiaire && $produits ? 'retenu' : 'incomplet';
        $d['signature'] = sha1(implode('|', [$this->normaliser($beneficiaire), json_encode(collect($produits)->map(fn ($p) => [$this->normaliser($p['libelle']), $p['quantite']])),
            json_encode(collect($pieces)->map(fn ($p) => [$p['numero'], $p['date']])), $this->normaliser($d['localite']), $this->normaliser($d['itineraire']), $numero, $date]));

        return $d;
    }

    /** Produits transportés : « trois cents (300) planches ordinaires (Ako), vingt (20) chevrons… ». */
    public function produits(string $corps): array
    {
        // « transport de cent (100)… », « transport cent (100)… » ou « transport pour traitement chimique de… »
        if (! preg_match('/transport\s+(?:pour\s+[^,()]{1,60}?\s+(?=d))?(?:de\s+|d[’\']\s*|des\s+)?(.+?)(?=,?\s+(?:se\s+trouvant|suivant|issue?s?\b|provenant|en\s+provenance|conform[ée]ment|achet|acquis|saisi|appartenant|à\s+partir|objet|selon|dans\s+le\s+cadre|est\b)|$)/iu', $corps, $m)) {
            return [];
        }
        $zone = $m[1];
        preg_match_all('/\(\s*(\d{1,3}(?:[\s.\x{202F}]\d{3})+(?![,.]\d)|\d+(?:[,.]\d+)?)\s*\)/u', $zone, $marques, PREG_OFFSET_CAPTURE);
        $lignes = [];
        $n = count($marques[0]);
        if ($n) {
            for ($i = 0; $i < $n; $i++) {
                $debut = $marques[0][$i][1] + strlen($marques[0][$i][0]);
                $libelle = substr($zone, $debut, ($i + 1 < $n ? $marques[0][$i + 1][1] : strlen($zone)) - $debut);
                if ($i + 1 < $n) {
                    // Le nombre en lettres de l'article suivant est retiré : « …grumes et cinquante-cinq »
                    $libelle = preg_replace('/(?:,|\s+et\s+)(?!.*(?:,|\s+et\s+)).*$/su', '', $libelle);
                } else {
                    // Après le dernier produit, la phrase continue : « …madriers, correspondant aux restes… »
                    $libelle = preg_replace('/[,;].*$/su', '', $libelle);
                }
                $lignes[] = [$this->quantite($marques[1][$i][0]), $libelle];
            }
        } else {
            preg_match_all('/(\d{1,3}(?:[\s.]\d{3})+|\d+)\s+([^\d,;]+?)(?=,|\s+et\s+\d|$)/u', $zone, $m2, PREG_SET_ORDER);
            foreach ($m2 as $x) {
                $lignes[] = [$this->quantite($x[1]), $x[2]];
            }
            if (! $lignes) {
                // Nombre écrit seulement en lettres : « deux cents billes de teck »
                $mots = implode('|', array_keys(self::NOMBRES));
                preg_match_all('/(?<!\p{L})((?:(?:'.$mots.')(?:[\s\-]+|$))+)([^,;]+?)(?=,|\s+et\s+(?:'.$mots.')\b|$)/iu', $zone, $m3, PREG_SET_ORDER);
                foreach ($m3 as $x) {
                    if ($valeur = $this->enLettres($x[1])) {
                        $lignes[] = [$valeur, $x[2]];
                    }
                }
            }
        }

        return collect($lignes)->map(function ($l) {
            $libelle = trim(preg_replace('/^\s*(?:de\s+|d[’\']\s*)/iu', '', $l[1]), " ,;.\t");

            $famille = $this->famille($libelle);
            // Seuls les volumes gardent des décimales ; une pièce se compte en unités
            $quantite = $famille === 'm3' ? round($l[0], 3) : (int) round($l[0]);

            return $quantite > 0 && $quantite < 10000000 && $libelle !== '' ? ['libelle' => mb_substr($libelle, 0, 255), 'quantite' => $quantite, 'famille' => $famille] : null;
        })->filter()->values()->all();
    }

    private const NOMBRES = ['un' => 1, 'une' => 1, 'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'six' => 6, 'sept' => 7, 'huit' => 8,
        'neuf' => 9, 'dix' => 10, 'onze' => 11, 'douze' => 12, 'treize' => 13, 'quatorze' => 14, 'quinze' => 15, 'seize' => 16, 'vingts' => 20,
        'vingt' => 20, 'trente' => 30, 'quarante' => 40, 'cinquante' => 50, 'soixante' => 60, 'cents' => 100, 'cent' => 100, 'mille' => 1000];

    /** « deux cent cinquante » → 250 ; « quatre-vingt-dix » → 90. */
    private function enLettres(string $texte): int
    {
        $total = 0;
        $courant = 0;
        foreach (preg_split('/[\s\-]+/', mb_strtolower(trim($texte)), -1, PREG_SPLIT_NO_EMPTY) as $mot) {
            $v = self::NOMBRES[$mot] ?? null;
            if ($v === null) {
                return 0;
            }
            if ($v === 1000) {
                $total += max(1, $courant) * 1000;
                $courant = 0;
            } elseif ($v === 100) {
                $courant = max(1, $courant) * 100;
            } elseif ($v === 20 && $courant % 100 === 4) {
                $courant = $courant - 4 + 80; // quatre-vingt
            } else {
                $courant += $v;
            }
        }

        return $total + $courant;
    }

    /** « 1 435 », « 1.435 » (milliers) ou « 3,055 » (décimales). */
    private function quantite(string $n): float
    {
        $n = preg_replace('/[\s\x{202F}\x{00A0}]/u', '', $n);
        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $n)) {
            return (float) str_replace('.', '', $n);
        }

        return (float) str_replace(',', '.', $n);
    }

    public function famille(string $libelle): string
    {
        $n = $this->normaliser($libelle);
        if (preg_match('/^(m3|m³|metres? cubes?)\b/u', $n) || preg_match('/^m\s*3\b/', $n)) {
            return 'm3';
        }
        foreach (self::FAMILLES as $cle => $famille) {
            if (str_contains($n, $cle)) {
                return $cle === 'tronc' ? 'grume' : (in_array($cle, ['fagot', 'stere'], true) ? 'chauffe' : $cle);
            }
        }

        return 'autre';
    }

    /** Pièces citées : nature, numéro et date (« quittance N°0479556 du 11 août 2020 »). */
    public function pieces(string $corps): array
    {
        preg_match_all('/N\s*[°o]\s*\.?\s*([A-Za-z0-9][^\s,;]*)|(?:en\s+date\s+du|\bdu|\ble)\s+'.self::DATE.'/u', $corps, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $pieces = [];
        $courante = null;
        $finPrecedente = 0;
        foreach ($m as $x) {
            $position = $x[0][1];
            if (! empty($x[1][0]) && $x[1][1] >= 0) {
                if ($courante) {
                    $pieces[] = $courante;
                }
                $courante = ['nature' => $this->nature(substr($corps, $finPrecedente, $position - $finPrecedente)), 'numero' => mb_substr($x[1][0], 0, 80), 'date' => null, 'fin' => $position + strlen($x[0][0])];
                $finPrecedente = $courante['fin'];
            } elseif (! empty($x[2][0])) {
                $date = $this->date($x[2][0]);
                if ($courante && $courante['date'] === null && $position - $courante['fin'] < 40) {
                    $courante['date'] = $date;
                } else {
                    if ($courante) {
                        $pieces[] = $courante;
                    }
                    $courante = ['nature' => $this->nature(substr($corps, $finPrecedente, $position - $finPrecedente)), 'numero' => null, 'date' => $date, 'fin' => $position + strlen($x[0][0])];
                }
                $finPrecedente = $position + strlen($x[0][0]);
            }
        }
        if ($courante) {
            $pieces[] = $courante;
        }

        return collect($pieces)->map(fn ($p) => ['nature' => $p['nature'], 'numero' => $p['numero'], 'date' => $p['date']])
            ->filter(fn ($p) => $p['numero'] || $p['date'])->values()->all();
    }

    private function nature(string $avant): string
    {
        $n = $this->normaliser(mb_substr($avant, -160));
        $meilleur = ['autre', -1];
        foreach (self::NATURES as $mot => $nature) {
            $p = strrpos($n, $mot);
            // À position égale, l'expression la plus longue (premier dans la liste) l'emporte
            if ($p !== false && $p + strlen($mot) > $meilleur[1]) {
                $meilleur = [$nature, $p + strlen($mot)];
            }
        }

        return $meilleur[0];
    }

    private function categorie(array $pieces, string $corps): string
    {
        $natures = collect($pieces)->pluck('nature');
        $present = fn (string $nature, string $mot) => $natures->contains($nature) || str_contains($corps, $mot);

        return match (true) {
            $present('coupe', 'autorisation de coupe') => 'coupe',
            $present('importation', 'importation') => 'importation',
            $present('vente', 'encheres') => 'vente',
            $present('enlevement', 'enlevement') => 'enlevement',
            $natures->intersect(['constat', 'quitus', 'confirmation', 'proces_verbal'])->isNotEmpty() || str_contains($corps, 'constat') || str_contains($corps, 'quitus') => 'constat',
            $present('demande', 'demande') => 'demande',
            default => 'autre',
        };
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} civilité, nom, qualité (le téléphone n'est pas relevé) */
    private function beneficiaire(string $corps): array
    {
        $fin = '(.+?)(?=,?\s*dans\s+les\s+conditions|$)';
        // « accordée à… », parfois sans préposition (« accordée Monsieur… », « est accordée X »), ou « en faveur de… »
        $motifs = ['/accord[ée]+s?\s+(?:à|a|au|aux)\s*,?\s+(?!usage|titre)'.$fin.'/isu', '/accord[ée]+s?\s+(?!pour\b|par\b|sous\b|dans\b|sur\b|en\b)'.$fin.'/isu',
            '/en\s+faveur\s+(?:de\s+la\s+|de\s+l[’\']\s*|du\s+|des\s+|de\s+|d[’\']\s*)'.$fin.'/isu',
            '/,\s+à\s+((?:Monsieur|Madame|Mademoiselle|M\.|Mme|la\s+soci[ée]t[ée]|l[’\']\s*entreprise|les\s+[ée]tablissements)\b.+?)(?=,?\s*dans\s+les\s+conditions|$)/isu'];
        $m = null;
        foreach ($motifs as $motif) {
            if (preg_match($motif, $corps, $m)) {
                break;
            }
            $m = null;
        }
        if (! $m) {
            return [null, null, null];
        }
        $civilite = null;
        $reste = trim($m[1]);
        if (preg_match('/^(Monsieur|Madame|Mademoiselle|Messieurs|Mesdames|M\.|Mme|Mlle|Dr|Docteur|la\s+soci[ée]t[ée]|l[’\']\s*entreprise|l[’\']\s*[ée]tablissement|les\s+[ée]tablissements|Ets\.?|la|le|les|l[’\'])\s*/iu', $reste, $c)) {
            $civilite = mb_substr(trim($c[1]), 0, 40);
            $reste = mb_substr($reste, mb_strlen($c[0]));
        }
        // Le téléphone n'est jamais relevé, même collé au nom (« … Cel : … »)
        $reste = preg_replace('/\s*[(\-–]?\s*(?:c[ée]l(?:l|lulaire)?|t[ée]l(?:[ée]phone)?|contacts?)\b\s*\.?\s*:?\s*[+\d][\d\s\/.\-–+]*/iu', ' ', $reste);
        // Tout autre numéro de téléphone (« Portable : 00 00 00 00 / … »)
        $reste = preg_replace('/(?:\s+\p{L}+\s*:)?\s*(?<!\d)\d{2}(?:[\s.]?\d{2}){3}(?!\d)(?:\s*\/\s*\d{2}(?:[\s.]?\d{2}){3})*/u', ' ', $reste);
        $parties = array_map('trim', explode(',', $reste));
        $nom = $this->nettoyer(array_shift($parties));
        if (! $nom || ! preg_match('/\p{L}{3}/u', $nom)) {
            return [$civilite, null, null];
        }
        $qualite = collect($parties)->reject(fn ($p) => preg_match('/c[ée]l|t[ée]l|\d{2}\s?\d{2}\s?\d{2}/iu', $p))->take(2)->implode(', ');

        return [$civilite, mb_substr($nom, 0, 255), $qualite ? (($q = $this->nettoyer($qualite)) ? mb_substr($q, 0, 255) : null) : null];
    }

    /** Régions du Togo : les fautes de frappe (« Plateux », « Maritme ») sont ramenées au nom exact ; une valeur inconnue est gardée telle quelle. */
    public const REGIONS = ['Maritime', 'Plateaux', 'Plateaux-Est', 'Plateaux-Ouest', 'Centrale', 'Kara', 'Savanes'];

    public function region(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $n = preg_replace(['/^(?:de\s+la|des|du|de|le|la|ka)\s+/', '/\s*-\s*/'], ['', '-'], $this->normaliser($v));
        foreach (array_reverse(self::REGIONS) as $r) {
            $cle = strtolower($r);
            $debut = mb_substr($n, 0, strlen($cle));
            if (str_contains($cle, '-') ? $debut === $cle : ($debut === $cle && ! preg_match('/^[a-z]/', (string) substr($n, strlen($cle), 1)))) {
                return $r;
            }
        }
        $mot = strtok($n, ' -');
        foreach (self::REGIONS as $r) {
            if (! str_contains($r, '-') && $mot && levenshtein($mot, strtolower($r)) <= 2) {
                return $r;
            }
        }

        return $v;
    }

    public function date(?string $texte): ?string
    {
        if (! $texte) {
            return null;
        }
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', trim($texte), $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
        }
        if (preg_match('/^(\d{1,2})(?:er)?\s+(\S+)\s+(\d{4})$/u', trim($texte), $m)) {
            $mois = self::MOIS[$this->normaliser($m[2])] ?? null;

            return $mois && checkdate($mois, (int) $m[1], (int) $m[3]) ? Carbon::create((int) $m[3], $mois, (int) $m[1])->toDateString() : null;
        }

        return null;
    }

    /** Valeur lisible : blancs de formulaire (« …… », « ____ ») retirés. */
    private function nettoyer(?string $v): ?string
    {
        $v = trim(preg_replace('/[_…]+|\.{2,}/u', ' ', (string) $v));
        $v = trim(preg_replace('/\s+/u', ' ', $v), " .,;:-–");

        return preg_match('/\p{L}{2}/u', $v) ? $v : null;
    }

    public function normaliser(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(Str::ascii((string) $s))));
    }
}
