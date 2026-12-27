<?php

namespace App\Http\Requests;

use App\Enums\NatureReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CoupeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type_autorisation_id' => ['required', Rule::exists('types_autorisation', 'id')->where('famille', 'coupe')],
            'classement' => ['nullable', 'in:BN,Teck'],
            'beneficiaire_id' => ['nullable', 'exists:operateurs,id'],
            'autorisation_origine_id' => ['nullable', 'exists:autorisations_coupe,id'],
            'nb_pieds' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'volume_m3' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'superficie_ha' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'lieu_dit' => ['nullable', 'string', 'max:150'], 'commune' => ['nullable', 'string', 'max:150'],
            'prefecture' => ['nullable', 'string', 'max:100'], 'region' => ['nullable', 'string', 'max:100'],
            'direction_id' => ['nullable', \Illuminate\Validation\Rule::exists('structures_suivi', 'id')->where('nature', 'direction_prefectorale')],
            'plantation_privee' => ['nullable', 'boolean'], 'donnees' => ['array'], 'donnees.*' => ['nullable', 'string', 'max:500'],
            'essences' => ['array'], 'essences.*.essence_id' => ['nullable', 'exists:essences,id'],
            'essences.*.nb_pieds' => ['nullable', 'integer', 'min:0'], 'essences.*.volume_m3' => ['nullable', 'numeric', 'min:0'],
            'references' => ['array'], 'references.*.nature' => ['nullable', Rule::enum(NatureReference::class)],
            'references.*.numero' => ['nullable', 'string', 'max:120'], 'references.*.date_reference' => ['nullable', 'date'],
            'references.*.structure_emettrice_id' => ['nullable', 'exists:structures_suivi,id'], 'references.*.avis' => ['nullable', 'string', 'max:200'],
            'structures' => ['array'], 'structures.*' => ['nullable', 'exists:structures_suivi,id'],
            'suite' => ['nullable', 'in:brouillon,imprimer,valider'],
        ];
    }

    public function attributes(): array
    {
        return ['type_autorisation_id' => 'type', 'nb_pieds' => 'nombre de pieds', 'volume_m3' => 'volume', 'superficie_ha' => 'superficie'];
    }
}
