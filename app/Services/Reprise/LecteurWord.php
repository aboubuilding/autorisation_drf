<?php

namespace App\Services\Reprise;

use App\Exceptions\RegleMetier;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Lit un .docx sans le modifier : paragraphes et zones colorées ou surlignées. */
class LecteurWord
{
    /** @return array{cree: ?string, modifie: ?string} dates enregistrées par Word dans le fichier */
    public function dates(string $contenu): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'drf');
        file_put_contents($tmp, $contenu);
        $zip = new ZipArchive;
        $xml = '';
        if ($zip->open($tmp) === true) {
            $xml = (string) $zip->getFromName('docProps/core.xml');
            $zip->close();
        }
        @unlink($tmp);
        $lire = fn (string $champ) => preg_match("/<dcterms:$champ\b[^>]*>(\d{4}-\d{2}-\d{2})/", $xml, $m) ? $m[1] : null;

        return ['cree' => $lire('created'), 'modifie' => $lire('modified')];
    }

    /** @return array{paragraphes: string[], surlignes: string[], texte: string} */
    public function lire(string $contenu): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'drf');
        file_put_contents($tmp, $contenu);
        try {
            $zip = new ZipArchive;
            if ($zip->open($tmp) !== true || ($xml = $zip->getFromName('word/document.xml')) === false) {
                throw new RegleMetier('Fichier Word illisible.');
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }
        $doc = new DOMDocument;
        if (! @$doc->loadXML($xml, LIBXML_NONET)) {
            throw new RegleMetier('Fichier Word illisible.');
        }
        $x = new DOMXPath($doc);
        $x->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphes = $surlignes = [];
        foreach ($x->query('//w:p') as $p) {
            $texte = $zone = '';
            foreach ($x->query('.//w:r', $p) as $r) {
                $morceau = '';
                foreach ($x->query('w:t|w:tab|w:br', $r) as $n) {
                    $morceau .= $n->localName === 't' ? $n->textContent : ' ';
                }
                $texte .= $morceau;
                $colore = $x->query('w:rPr/w:highlight[@w:val!="none"] | w:rPr/w:shd[@w:fill!="auto" and @w:fill!="FFFFFF"]', $r)->length > 0;
                if ($colore) {
                    $zone .= $morceau;
                } elseif (trim($zone) !== '') {
                    $surlignes[] = trim($zone);
                    $zone = '';
                }
            }
            if (trim($zone) !== '') {
                $surlignes[] = trim($zone);
            }
            if (trim($texte) !== '') {
                $paragraphes[] = trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texte)));
            }
        }

        return ['paragraphes' => $paragraphes, 'surlignes' => $surlignes, 'texte' => implode("\n", $paragraphes)];
    }
}
