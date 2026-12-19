<?php

namespace App\Http\Requests;

use App\Enums\NatureReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Un brouillon peut être incomplet ; les erreurs bloquantes sont contrôlées à la soumission. */
class TransportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'autorisation_importation_id' => ['required', 'exists:autorisations_source,id'],
            'quittance_id' => ['nullable', 'exists:quittances,id'],
            'quittance_numero' => ['nullable', 'string', 'max:60', 'unique:quittances,numero'],
            'quittance_date' => ['nullable', 'required_with:quittance_numero', 'date', 'before_or_equal:today'],
            'quittance_montant' => ['nullable', 'integer', 'min:0'],
            'quantites' => ['array'], 'quantites.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'itineraire_id' => ['nullable', 'exists:itineraires,id'], 'itineraire_texte' => ['nullable', 'string', 'max:2000'],
            'vehicule' => ['nullable', 'string', 'max:200'], 'prefecture_suivi_id' => ['nullable', 'exists:structures_suivi,id'],
            'structures' => ['array'], 'structures.*' => ['nullable', 'exists:structures_suivi,id'],
            'references' => ['array'], 'references.*.nature' => ['nullable', Rule::enum(NatureReference::class)],
            'references.*.numero' => ['nullable', 'string', 'max:120'], 'references.*.date_reference' => ['nullable', 'date'],
            'references.*.structure_emettrice_id' => ['nullable', 'exists:structures_suivi,id'], 'references.*.avis' => ['nullable', 'string', 'max:200'],
            'suite' => ['nullable', 'in:brouillon,soumettre,valider'],
        ];
    }

    public function attributes(): array
    {
        return ['autorisation_importation_id' => 'dossier source', 'quittance_numero' => 'numéro de quittance',
            'quittance_date' => 'date de la quittance', 'quantites.*' => 'quantité', 'itineraire_texte' => 'itinéraire'];
    }
}
