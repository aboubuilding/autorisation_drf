<?php

namespace App\Services\Document;

use App\Exceptions\RegleMetier;
use App\Models\{Parametre, TypeAutorisation};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;

/** Versions des modèles de documents : fichiers sur disque, index dans les paramètres. */
class ModeleService
{
    public function versions(TypeAutorisation $type): array
    {
        return json_decode((string) Parametre::valeur("modeles.{$type->code}"), true) ?: [];
    }

    /** Chemin du modèle actif s'il a le format demandé. */
    public function actif(TypeAutorisation $type, string $extension): ?string
    {
        $chemin = $type->modele_document;

        return $chemin && str_ends_with($chemin, ".$extension") && Storage::disk('local')->exists($chemin) ? $chemin : null;
    }

    public function televerser(TypeAutorisation $type, UploadedFile $fichier): array
    {
        $ext = strtolower($fichier->getClientOriginalExtension());
        $ext = $ext === 'htm' ? 'html' : $ext;
        if (! in_array($ext, ['docx', 'html'], true)) {
            throw new RegleMetier('Le modèle doit être un fichier .docx ou .html.');
        }
        $versions = $this->versions($type);
        $n = count($versions) + 1;
        $chemin = $fichier->storeAs("modeles/{$type->code}", "v$n.$ext", 'local');
        $versions[] = ['version' => $n, 'chemin' => $chemin, 'nom' => $fichier->getClientOriginalName(), 'date' => now()->toDateTimeString()];
        Parametre::definir("modeles.{$type->code}", json_encode($versions), 'modeles');

        return $this->manquantes($type, $chemin);
    }

    /** Balises attendues mais absentes du modèle. */
    public function manquantes(TypeAutorisation $type, string $chemin): array
    {
        if (str_ends_with($chemin, '.docx')) {
            $presentes = (new TemplateProcessor(Storage::disk('local')->path($chemin)))->getVariables();
        } else {
            preg_match_all('/\$\{(\w+)\}/', Storage::disk('local')->get($chemin), $m);
            $presentes = $m[1];
        }
        $essentielles = $type->famille->value === 'transport'
            ? ['numero_complet', 'phrase_quantites', 'qte_totale', 'qte_acquittee', 'qte_restante', 'itineraire', 'date_signature', 'signataire', 'copies']
            : ['numero_complet', 'vus', 'article_1', 'date_signature', 'signataire', 'copies'];
        // « numero » seul (suivi du suffixe écrit dans le modèle) convient aussi
        if (in_array('numero', $presentes, true)) {
            $presentes[] = 'numero_complet';
        }

        return array_values(array_diff($essentielles, $presentes));
    }

    /** Active une version ; 0 revient au gabarit livré avec l'application. */
    public function activer(TypeAutorisation $type, int $version): void
    {
        $chemin = null;
        if ($version > 0) {
            $chemin = collect($this->versions($type))->firstWhere('version', $version)['chemin']
                ?? throw new RegleMetier('Version inconnue.');
        }
        $type->update(['modele_document' => $chemin]);
    }
}
