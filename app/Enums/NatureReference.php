<?php

namespace App\Enums;

enum NatureReference: string
{
    use Libelle;

    case Demande = 'demande';
    case Decret = 'decret';
    case AutorisationOrigine = 'autorisation_origine';
    case AutorisationPrelevement = 'autorisation_prelevement';
    case Constat = 'constat';
    case ConfirmationConstat = 'confirmation_constat';
    case ProcesVerbal = 'proces_verbal';
    case AttestationPlantation = 'attestation_plantation';
    case FicheEtude = 'fiche_etude_sylvicole';
    case Quittance = 'quittance';

    public function libelle(): string
    {
        return match ($this) {
            self::Demande => 'Demande',
            self::Decret => 'Décret',
            self::AutorisationOrigine => 'Autorisation d’origine',
            self::AutorisationPrelevement => 'Autorisation de prélèvement',
            self::Constat => 'Constat',
            self::ConfirmationConstat => 'Confirmation de constat',
            self::ProcesVerbal => 'Procès-verbal de constat d’abattage',
            self::AttestationPlantation => 'Attestation de plantation privée',
            self::FicheEtude => 'Fiche d’étude sylvicole',
            self::Quittance => 'Quittance',
        };
    }
}
