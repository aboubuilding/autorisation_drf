<?php

namespace App\Enums;

enum TypeAnomalie: string
{
    use Libelle;

    case PdfManquant = 'pdf_manquant';
    case EmpreinteDifferente = 'empreinte_differente';
    case JsonOrphelin = 'json_orphelin';
    case TrouNumerotation = 'trou_numerotation';
    case DoublonNumero = 'doublon_numero';

    public function libelle(): string
    {
        return match ($this) {
            self::PdfManquant => 'PDF manquant',
            self::EmpreinteDifferente => 'Empreinte différente',
            self::JsonOrphelin => 'JSON orphelin',
            self::TrouNumerotation => 'Trou de numérotation',
            self::DoublonNumero => 'Doublon de numéro',
        };
    }
}
