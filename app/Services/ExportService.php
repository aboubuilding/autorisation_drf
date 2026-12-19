<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\{Csv, Xlsx};

/** Exports Excel, CSV et PDF ; chaque export est journalisé. */
class ExportService
{
    public function telecharger(string $titre, array $entetes, iterable $lignes, string $format = 'xlsx')
    {
        AuditService::noter('export', null, null, ['titre' => $titre, 'format' => $format]);
        $nom = \Illuminate\Support\Str::slug($titre).'-'.now()->format('Ymd-His').".$format";
        if ($format === 'pdf') {
            return Pdf::loadView('exports.table', compact('titre', 'entetes', 'lignes'))->setPaper('a4', 'landscape')->download($nom);
        }
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $n = 1;
        foreach (collect([$entetes])->concat($lignes) as $ligne) {
            foreach (array_values((array) $ligne) as $i => $v) {
                // Les textes restent des textes (pas de formule injectée)
                $type = is_int($v) || is_float($v) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING;
                $feuille->setCellValueExplicit([$i + 1, $n], $v ?? '', $type);
            }
            $n++;
        }
        $feuille->getStyle('1:1')->getFont()->setBold(true);
        foreach (range(1, count($entetes)) as $c) {
            $feuille->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $writer = $format === 'csv' ? (new Csv($classeur))->setDelimiter(';')->setUseBOM(true) : new Xlsx($classeur);

        return response()->streamDownload(fn () => $writer->save('php://output'), $nom);
    }
}
