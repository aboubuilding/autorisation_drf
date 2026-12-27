<?php

namespace App\Services\Reprise;

use App\Exceptions\RegleMetier;

/**
 * Lit le texte d'un ancien fichier Word (.doc, Word 97 à 2003, et Word 6/95 en repli) sans le modifier
 * et sans logiciel externe : conteneur OLE, puis table des pièces du document.
 */
class LecteurDoc
{
    private string $donnees;

    private int $tailleSecteur;

    private array $chaine = [];

    private array $miniChaine = [];

    private array $entrees = [];

    private string $miniFlux = '';

    /** @return array{paragraphes: string[], surlignes: string[], texte: string} */
    public function lire(string $contenu): array
    {
        $this->ouvrir($contenu);
        $doc = $this->flux('WordDocument') ?? throw new RegleMetier('Fichier Word illisible.');
        $u16 = fn (string $s, int $p) => unpack('v', substr($s, $p, 2))[1];
        $u32 = fn (string $s, int $p) => unpack('V', substr($s, $p, 4))[1];
        if (strlen($doc) < 0x200 || $u16($doc, 0) !== 0xA5EC) {
            throw new RegleMetier('Fichier Word illisible.');
        }
        $nFib = $u16($doc, 2);
        $options = $u16($doc, 0x0A);
        if ($options & 0x0100) {
            throw new RegleMetier('Fichier Word protégé par un mot de passe.');
        }

        if ($nFib < 0x00C1) {
            // Word 6/95 : texte d'un seul tenant, sur un octet par caractère
            $debut = $u32($doc, 0x18);
            $texte = mb_convert_encoding(substr($doc, $debut, $u32($doc, 0x1C) - $debut), 'UTF-8', 'Windows-1252');
        } else {
            $table = $this->flux($options & 0x0200 ? '1Table' : '0Table') ?? throw new RegleMetier('Fichier Word illisible.');
            $texte = $this->pieces($doc, $table, $u32($doc, 0x01A2), $u32($doc, 0x01A6), $u32($doc, 0x4C));
        }

        return $this->paragraphes($texte);
    }

    /** @return array{cree: ?string, modifie: ?string} dates enregistrées par Word (résumé du document) */
    public function dates(string $contenu): array
    {
        $vide = ['cree' => null, 'modifie' => null];
        try {
            $this->ouvrir($contenu);
            $resume = $this->flux("\x05SummaryInformation");
        } catch (\Throwable) {
            return $vide;
        }
        if (! $resume || strlen($resume) < 48) {
            return $vide;
        }
        $section = unpack('V', substr($resume, 44, 4))[1];
        $nombre = unpack('V', substr($resume, $section + 4, 4))[1];
        $dates = $vide;
        for ($i = 0; $i < min($nombre, 64); $i++) {
            [, $id, $decalage] = unpack('V2', substr($resume, $section + 8 + $i * 8, 8)) + [0, 0, 0];
            $cle = [12 => 'cree', 13 => 'modifie'][$id] ?? null;
            $p = $section + $decalage;
            if (! $cle || unpack('V', substr($resume, $p, 4))[1] !== 64) {
                continue;
            }
            // FILETIME : centaines de nanosecondes depuis 1601
            [, $bas, $haut] = unpack('V2', substr($resume, $p + 4, 8));
            $secondes = (int) (($haut * 4294967296 + $bas) / 10000000) - 11644473600;
            if ($secondes > 315532800 && $secondes < time() + 86400) {
                $dates[$cle] = gmdate('Y-m-d', $secondes);
            }
        }

        return $dates;
    }

    private function pieces(string $doc, string $table, int $fcClx, int $lcbClx, int $ccpText): string
    {
        $clx = substr($table, $fcClx, $lcbClx);
        $p = 0;
        while ($p < strlen($clx) && ord($clx[$p]) === 0x01) {
            $p += 3 + unpack('v', substr($clx, $p + 1, 2))[1];
        }
        if ($p >= strlen($clx) || ord($clx[$p]) !== 0x02) {
            throw new RegleMetier('Fichier Word illisible.');
        }
        $taille = unpack('V', substr($clx, $p + 1, 4))[1];
        $plc = substr($clx, $p + 5, $taille);
        $n = intdiv($taille - 4, 12);
        $texte = '';
        $lus = 0;
        for ($i = 0; $i < $n && $lus < $ccpText; $i++) {
            $debut = unpack('V', substr($plc, $i * 4, 4))[1];
            $fin = unpack('V', substr($plc, ($i + 1) * 4, 4))[1];
            $nb = min($fin - $debut, $ccpText - $lus);
            $fc = unpack('V', substr($plc, ($n + 1) * 4 + $i * 8 + 2, 4))[1];
            if ($fc & 0x40000000) {
                $texte .= mb_convert_encoding(substr($doc, ($fc & 0x3FFFFFFF) >> 1, $nb), 'UTF-8', 'Windows-1252');
            } else {
                $texte .= mb_convert_encoding(substr($doc, $fc, $nb * 2), 'UTF-8', 'UTF-16LE');
            }
            $lus += $nb;
        }

        return $texte;
    }

    /** Paragraphes, sans les codes de champ (seul le résultat affiché est gardé). */
    private function paragraphes(string $texte): array
    {
        $texte = preg_replace('/\x13[^\x13\x14\x15]*\x14([^\x13\x15]*)\x15/u', '$1', $texte);
        $texte = preg_replace('/\x13[^\x13\x15]*\x15/u', '', $texte);
        $texte = strtr($texte, ["\r" => "\n", "\x07" => "\n", "\x0C" => "\n", "\x0B" => ' ', "\t" => ' ', "\u{00A0}" => ' ', "\x1E" => '-', "\x1F" => '']);
        $texte = preg_replace('/[\x00-\x08\x0E-\x1F]/u', '', $texte);
        $paragraphes = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), explode("\n", $texte)), fn ($l) => $l !== ''));

        return ['paragraphes' => $paragraphes, 'surlignes' => [], 'texte' => implode("\n", $paragraphes)];
    }

    /* Conteneur OLE (Compound File Binary) */

    private function ouvrir(string $contenu): void
    {
        if (strlen($contenu) < 512 || substr($contenu, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw new RegleMetier('Fichier Word illisible.');
        }
        $this->donnees = $contenu;
        $this->tailleSecteur = 1 << unpack('v', substr($contenu, 30, 2))[1];
        $miniDebut = unpack('V', substr($contenu, 60, 4))[1];
        $difatDebut = unpack('V', substr($contenu, 68, 4))[1];
        $racine = unpack('V', substr($contenu, 48, 4))[1];

        // Secteurs de la table d'allocation : 109 dans l'en-tête, la suite chaînée
        $fat = array_values(unpack('V109', substr($contenu, 76, 436)));
        for ($s = $difatDebut, $garde = 0; $s < 0xFFFFFFFA && $garde < 10000; $garde++) {
            $bloc = array_values(unpack('V*', $this->secteur($s)));
            $s = array_pop($bloc);
            array_push($fat, ...$bloc);
        }
        $this->chaine = [];
        foreach ($fat as $s) {
            if ($s < 0xFFFFFFFA) {
                array_push($this->chaine, ...array_values(unpack('V*', $this->secteur($s))));
            }
        }
        $this->miniChaine = $miniDebut < 0xFFFFFFFA ? array_values(unpack('V*', $this->lireChaine($miniDebut))) : [];

        $this->entrees = [];
        $repertoire = $this->lireChaine($racine);
        for ($p = 0; $p + 128 <= strlen($repertoire); $p += 128) {
            $e = substr($repertoire, $p, 128);
            $long = unpack('v', substr($e, 64, 2))[1];
            if ($long < 2 || $long > 64) {
                continue;
            }
            $nom = mb_convert_encoding(substr($e, 0, $long - 2), 'UTF-8', 'UTF-16LE');
            $this->entrees[$nom] = ['debut' => unpack('V', substr($e, 116, 4))[1], 'taille' => unpack('V', substr($e, 120, 4))[1], 'type' => ord($e[66])];
        }
        $r = $this->entrees['Root Entry'] ?? null;
        $this->miniFlux = $r ? substr($this->lireChaine($r['debut']), 0, $r['taille']) : '';
    }

    private function flux(string $nom): ?string
    {
        $e = $this->entrees[$nom] ?? null;
        if (! $e || $e['type'] !== 2) {
            return null;
        }
        if ($e['taille'] >= 4096) {
            return substr($this->lireChaine($e['debut']), 0, $e['taille']);
        }
        $data = '';
        for ($s = $e['debut'], $garde = 0; $s < 0xFFFFFFFA && $garde < 100000; $s = $this->miniChaine[$s] ?? 0xFFFFFFFE, $garde++) {
            $data .= substr($this->miniFlux, $s * 64, 64);
        }

        return substr($data, 0, $e['taille']);
    }

    private function lireChaine(int $s): string
    {
        $data = '';
        for ($garde = 0; $s < 0xFFFFFFFA && $garde < 1000000; $s = $this->chaine[$s] ?? 0xFFFFFFFE, $garde++) {
            $data .= $this->secteur($s);
        }

        return $data;
    }

    private function secteur(int $s): string
    {
        return substr($this->donnees, ($s + 1) * $this->tailleSecteur, $this->tailleSecteur);
    }
}
