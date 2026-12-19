<?php

namespace App\Services\Document;

use App\Models\{Parametre, TypeAutorisation};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class MoteurBlade implements MoteurDocument
{
    public function __construct(private ModeleService $modeles) {}

    public function pdf(TypeAutorisation $type, array $balises): string
    {
        return Pdf::loadHTML($this->html($type, $balises))->setPaper('a4', 'portrait')->output();
    }

    /** Modèle téléversé (HTML à balises ${…}, jamais compilé) ou gabarit Blade livré. */
    public function html(TypeAutorisation $type, array $b): string
    {
        $actif = $this->modeles->actif($type, 'html');
        if ($actif) {
            $html = Storage::disk('local')->get($actif);

            return preg_replace_callback('/\$\{(\w+)\}/', function ($m) use ($b) {
                $v = $b[$m[1]] ?? '';
                if ($m[1] === 'qr') {
                    return $v ? '<img src="'.$v.'" style="width:24mm">' : '';
                }

                return is_array($v) ? implode('<br>', array_map('e', $v)) : e((string) $v);
            }, $html);
        }

        return view($this->vue($type), ['b' => $b, 'direction' => $this->direction()])->render();
    }

    public function vue(TypeAutorisation $type): string
    {
        $gabarit = $type->champ('gabarit');
        if ($gabarit && view()->exists("documents.$gabarit")) {
            return "documents.$gabarit";
        }

        return $type->famille->value === 'coupe' ? 'documents.coupe' : 'documents.transport';
    }

    public function direction(): array
    {
        return collect(['adresse', 'boite_postale', 'telephone', 'fax', 'email'])
            ->mapWithKeys(fn ($c) => [$c => Parametre::valeur("direction_$c", '')])->all();
    }
}
