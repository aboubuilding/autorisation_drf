<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use Illuminate\Support\Facades\{File, Process};
use Illuminate\Support\Str;

/** Conversion en ligne de commande (docx → pdf, doc → docx). */
class LibreOffice
{
    public function disponible(): bool
    {
        return is_file((string) config('drf.libreoffice'));
    }

    public function convertir(string $contenu, string $de, string $vers): string
    {
        if (! $this->disponible()) {
            throw new RegleMetier('LibreOffice n’est pas installé (variable LIBREOFFICE_PATH).');
        }
        $dossier = storage_path('app/private/conversion/'.Str::uuid());
        File::ensureDirectoryExists($dossier);
        try {
            File::put("$dossier/source.$de", $contenu);
            $r = Process::timeout(120)->run([config('drf.libreoffice'), '--headless', '--convert-to', $vers, '--outdir', $dossier, "$dossier/source.$de"]);
            if (! $r->successful() || ! is_file("$dossier/source.$vers")) {
                throw new RegleMetier('La conversion du document a échoué.');
            }

            return File::get("$dossier/source.$vers");
        } finally {
            File::deleteDirectory($dossier);
        }
    }
}
