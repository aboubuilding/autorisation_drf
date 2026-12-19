<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\{AutorisationSource, Quittance};

class QuittanceService
{
    public function creer(AutorisationSource $source, array $data): Quittance
    {
        if (Quittance::where('numero', $data['numero'])->exists()) {
            throw new RegleMetier("La quittance n° {$data['numero']} existe déjà.");
        }

        return $source->quittances()->create(collect($data)->only(['numero', 'date_quittance', 'montant', 'observations'])->all());
    }

    public function modifier(Quittance $q, array $data): Quittance
    {
        if ($q->transportActif()->exists()) {
            throw new RegleMetier('Une quittance déjà utilisée n’est plus modifiable.');
        }
        $q->update(collect($data)->only(['autorisation_importation_id', 'numero', 'date_quittance', 'montant', 'observations'])->all());

        return $q;
    }
}
