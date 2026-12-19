<?php

namespace App\Services\Document;

use App\Models\TypeAutorisation;

/** Interface commune des deux moteurs (DOCUMENT_ENGINE=word|blade). */
interface MoteurDocument
{
    /** Contenu binaire du PDF pour les balises données. */
    public function pdf(TypeAutorisation $type, array $balises): string;
}
