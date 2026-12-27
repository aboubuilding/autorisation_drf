<?php

namespace App\Services;

use App\Services\Reprise\{LecteurDoc, LecteurWord};
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Aperçu d'un document Word dans la page, sans LibreOffice : le fichier est rendu en HTML (PhpWord), ou, à défaut,
 * son texte paragraphe par paragraphe. L'original n'est jamais modifié ; le rendu est mis en cache par empreinte.
 * La page d'aperçu est servie isolée (CSP sandbox, aucun script) : le contenu d'un document ne s'exécute jamais.
 */
class ApercuDocument
{
    private const LECTEURS = ['docx' => 'Word2007', 'docm' => 'Word2007', 'doc' => 'MsDoc', 'rtf' => 'RTF', 'odt' => 'ODText'];

    public function __construct(private LecteurWord $docx, private LecteurDoc $doc) {}

    public static function prevoit(?string $extension): bool
    {
        return isset(self::LECTEURS[strtolower((string) $extension)]);
    }

    /** Page HTML complète de l'aperçu. */
    public function html(string $contenu, string $extension, string $titre): string
    {
        $extension = strtolower($extension);
        $cache = 'apercus/'.hash('sha256', $contenu).'.html';
        if (! Storage::disk('local')->exists($cache)) {
            Storage::disk('local')->put($cache, $this->corps($contenu, $extension));
        }

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>'.e($titre).'</title><style>'
            .'html{background:#e9ecef}body{box-sizing:border-box;max-width:21cm;min-height:29.7cm;margin:12px auto;padding:1.6cm 1.8cm;'
            .'background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);font-family:"Times New Roman",serif;font-size:12pt;color:#000;overflow-wrap:anywhere}'
            .'table{border-collapse:collapse;max-width:100%}td,th{vertical-align:top}img{max-width:100%;height:auto}p{margin:0 0 .35em}'
            .'.texte-seul{font-family:system-ui,sans-serif;font-size:10pt;color:#555;border-bottom:1px solid #ddd;margin-bottom:1em;padding-bottom:.5em}'
            .'</style></head><body>'.Storage::disk('local')->get($cache).'</body></html>';
    }

    /** Réponse isolée : ni script, ni ressource externe, ni accès à l'application. */
    public function reponse(string $contenu, string $extension, string $titre): Response
    {
        return response($this->html($contenu, $extension, $titre), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Corps HTML : rendu mis en forme si possible, sinon texte seul. */
    private function corps(string $contenu, string $extension): string
    {
        // Le lecteur .doc de PhpWord perd l'essentiel du contenu : texte seul, lu par le lecteur de l'application
        if ($extension !== 'doc') {
            try {
                return $this->rendu($contenu, $extension);
            } catch (Throwable) {
                // texte seul ci-dessous
            }
        }
        try {
            $lu = $extension === 'doc' ? $this->doc->lire($contenu) : $this->docx->lire($contenu);
        } catch (Throwable) {
            return '<p class="texte-seul">Aperçu indisponible pour ce fichier : téléchargez-le pour l’ouvrir.</p>';
        }

        return '<p class="texte-seul">Aperçu du texte (mise en forme non reproduite).</p>'
            .collect($lu['paragraphes'])->map(fn ($p) => '<p>'.e($p).'</p>')->implode('');
    }

    private function rendu(string $contenu, string $extension): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'drf');
        file_put_contents($tmp, $contenu);
        try {
            $html = IOFactory::createWriter(IOFactory::load($tmp, self::LECTEURS[$extension]), 'HTML')->getContent();
        } finally {
            @unlink($tmp);
        }
        // Styles du document et contenu du corps seulement ; tout script éventuel est retiré (la page est de toute façon isolée)
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $styles);
        $corps = preg_match('#<body[^>]*>(.*)</body>#is', $html, $m) ? $m[1] : $html;
        $corps = preg_replace('#<script\b.*?</script>#is', '', $corps);
        $css = preg_replace('#\b(html|body)\s*\{[^}]*\}#i', '', implode("\n", $styles[1]));

        return ($css ? '<style>'.str_replace('</', '', $css).'</style>' : '').$corps;
    }
}
