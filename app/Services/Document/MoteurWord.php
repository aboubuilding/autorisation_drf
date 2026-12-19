<?php

namespace App\Services\Document;

use App\Exceptions\RegleMetier;
use App\Models\{Parametre, TypeAutorisation};
use App\Services\LibreOffice;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\{IOFactory, PhpWord, Settings, TemplateProcessor};

/** Modèle Word à balises rempli par PhpWord, converti en PDF par LibreOffice. */
class MoteurWord implements MoteurDocument
{
    public function __construct(private ModeleService $modeles, private LibreOffice $office) {}

    public function pdf(TypeAutorisation $type, array $balises): string
    {
        return $this->office->convertir($this->docx($type, $balises), 'docx', 'pdf');
    }

    public function docx(TypeAutorisation $type, array $b): string
    {
        Settings::setOutputEscapingEnabled(true);
        $actif = $this->modeles->actif($type, 'docx');
        $modele = $actif ? Storage::disk('local')->path($actif) : $this->modeleParDefaut($type);
        $tp = new TemplateProcessor($modele);
        foreach ($tp->getVariables() as $variable) {
            $v = $b[$variable] ?? '';
            if ($variable === 'qr') {
                $v = '';
            }
            $texte = is_array($v) ? implode("\n", $v) : (string) $v;
            // Retours à la ligne Word
            Settings::setOutputEscapingEnabled(false);
            $tp->setValue($variable, str_replace("\n", '</w:t><w:br/><w:t>', htmlspecialchars($texte, ENT_XML1)));
        }
        $sortie = tempnam(sys_get_temp_dir(), 'drf');
        $tp->saveAs($sortie);
        $contenu = file_get_contents($sortie);
        unlink($sortie);

        return $contenu;
    }

    /** Modèle Word de base généré lorsque aucun modèle n'a été téléversé. */
    private function modeleParDefaut(TypeAutorisation $type): string
    {
        $chemin = storage_path("app/private/modeles/{$type->code}/defaut.docx");
        if (is_file($chemin)) {
            return $chemin;
        }
        @mkdir(dirname($chemin), 0775, true);
        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $page = $word->addSection(['marginLeft' => 1100, 'marginRight' => 1100]);
        $centre = ['alignment' => 'center'];
        $justifie = ['alignment' => 'both'];
        $page->addText('RÉPUBLIQUE TOGOLAISE', ['bold' => true], $centre);
        $page->addText('Ministère de l’Environnement, des Ressources forestières, de la Protection côtière et du Changement climatique', [], $centre);
        $page->addText('N° ${numero_complet}', ['bold' => true]);
        $page->addText('${titre}', ['bold' => true, 'size' => 14], $centre);
        if ($type->famille->value === 'transport') {
            $page->addText('${phrase_quantites}', [], $justifie);
            foreach (['Quantité totale' => 'qte_totale', 'Quantité déjà transportée' => 'qte_deja', 'Quantité acquittée' => 'qte_acquittee',
                'Quantité restante' => 'qte_restante', 'Itinéraire' => 'itineraire', 'Véhicule' => 'vehicule', 'Suivi' => 'prefecture_suivi'] as $l => $c) {
                $page->addText("- $l : \${{$c}}", [], $justifie);
            }
        } else {
            $page->addText('${vus}', [], $justifie);
            $page->addText('ARRÊTE', ['bold' => true], $centre);
            $page->addText('Article 1 : ${article_1}', [], $justifie);
        }
        $page->addTextBreak();
        $page->addText('${lieu_signature}, le ${date_signature}', [], ['alignment' => 'right']);
        $page->addText('${signataire_fonction}', ['bold' => true], ['alignment' => 'right']);
        $page->addTextBreak(3);
        $page->addText('${signataire}', ['bold' => true], ['alignment' => 'right']);
        $page->addText('Copie :', ['underline' => 'single']);
        $page->addText('${copies}', ['size' => 10]);
        $page->addFooter()->addText(Parametre::valeur('direction_adresse', ''), ['size' => 8], $centre);
        IOFactory::createWriter($word, 'Word2007')->save($chemin);

        return $chemin;
    }
}
