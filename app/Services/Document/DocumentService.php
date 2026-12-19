<?php

namespace App\Services\Document;

use App\Models\{AutorisationCoupe, Parametre, Transport};
use Barryvdh\DomPDF\Facade\Pdf;

class DocumentService
{
    public function __construct(private BalisesService $balises) {}

    public function moteur(): MoteurDocument
    {
        return app(config('drf.document_engine') === 'word' ? MoteurWord::class : MoteurBlade::class);
    }

    public function pdf(Transport|AutorisationCoupe $d): string
    {
        return $this->moteur()->pdf($d->type, $this->balises->pour($d));
    }

    public function docx(Transport|AutorisationCoupe $d): string
    {
        return app(MoteurWord::class)->docx($d->type, $this->balises->pour($d));
    }

    /** Aperçu HTML d'un dossier (brouillon compris). */
    public function html(Transport|AutorisationCoupe $d): string
    {
        return app(MoteurBlade::class)->html($d->type, $this->balises->pour($d));
    }

    /** Papier pré-imprimé : seules les zones variables, avec le décalage de l'imprimante. */
    public function preimprime(Transport|AutorisationCoupe $d, string $imprimante = 'defaut'): string
    {
        $b = $this->balises->pour($d);
        if ($d instanceof Transport) {
            $b['detail_quantites'] = "Quantité totale : {$b['qte_totale']}\nQuantité déjà transportée : {$b['qte_deja']}\n"
                ."Quantité acquittée : {$b['qte_acquittee']}\nQuantité restante : {$b['qte_restante']}";
        }
        $b['vus'] = implode("\n", (array) ($b['vus'] ?? []));

        return Pdf::loadView('documents.preimprime', [
            'b' => $b, 'positions' => config('preimpression.'.$d->famille()), 'decalage' => $this->decalage($imprimante),
        ])->setPaper('a4', 'portrait')->output();
    }

    public function decalage(string $imprimante): array
    {
        $d = json_decode((string) Parametre::valeur("decalage.$imprimante"), true);

        return ['x' => (float) ($d['x'] ?? 0), 'y' => (float) ($d['y'] ?? 0)];
    }
}
