<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegularisationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'autorisation_importation_id' => ['required', 'exists:autorisations_source,id'],
            'numero' => ['required', 'integer', 'min:1'], 'date_signature' => ['required', 'date', 'before_or_equal:today'],
            'quittance_id' => ['nullable', 'required_without:quittance_numero', 'exists:quittances,id'],
            'quittance_numero' => ['nullable', 'string', 'max:60', 'unique:quittances,numero'],
            'quittance_date' => ['nullable', 'required_with:quittance_numero', 'date'],
            'itineraire_texte' => ['nullable', 'string', 'max:2000'],
            'quantites' => ['required', 'array'], 'quantites.*' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return ['autorisation_importation_id' => 'importation', 'numero' => 'numéro', 'date_signature' => 'date',
            'quittance_id' => 'quittance', 'quittance_numero' => 'numéro de quittance', 'quittance_date' => 'date de quittance', 'quantites' => 'lignes'];
    }
}
