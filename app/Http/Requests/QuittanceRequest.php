<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuittanceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'autorisation_importation_id' => ['required', 'exists:autorisations_source,id'],
            'numero' => ['required', 'string', 'max:60', Rule::unique('quittances', 'numero')->ignore($this->route('quittance'))],
            'date_quittance' => ['required', 'date', 'before_or_equal:today'],
            'montant' => ['nullable', 'integer', 'min:0'], 'observations' => ['nullable', 'string', 'max:1000'],
            'piece' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:15360'],
        ];
    }

    public function attributes(): array
    {
        return ['autorisation_importation_id' => 'dossier source', 'numero' => 'numéro', 'date_quittance' => 'date', 'piece' => 'pièce jointe'];
    }
}
