<?php

namespace App\Http\Requests;

use App\Enums\NatureSource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SourceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type_transport_id' => ['required', Rule::exists('types_autorisation', 'id')->where('famille', 'transport')],
            'operateur_id' => ['required', 'exists:operateurs,id'],
            'nature_source' => ['required', Rule::enum(NatureSource::class)],
            'reference' => ['required', 'string', 'max:120', Rule::unique('autorisations_source', 'reference')->ignore($this->route('source'))],
            'date_autorisation' => ['required', 'date', 'before_or_equal:today'],
            'provenance_localite' => ['nullable', 'string', 'max:150'], 'provenance_prefecture' => ['nullable', 'string', 'max:100'],
            'provenance_region' => ['nullable', 'string', 'max:100'], 'provenance_pays' => ['nullable', 'string', 'max:100'],
            'observations' => ['nullable', 'string', 'max:2000'], 'motif' => ['nullable', 'string', 'max:500'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.produit_id' => ['required', 'distinct', 'exists:produits,id'],
            'lignes.*.quantite_autorisee' => ['required', 'integer', 'min:1', 'max:100000000'],
            'lignes.*.quantite_anterieure' => ['nullable', 'integer', 'min:0', 'lte:lignes.*.quantite_autorisee'],
            'piece' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:15360'],
        ];
    }

    public function attributes(): array
    {
        return ['type_transport_id' => 'type de transport', 'operateur_id' => 'opérateur', 'reference' => 'référence',
            'date_autorisation' => 'date', 'lignes' => 'lignes de produits', 'lignes.*.produit_id' => 'produit',
            'lignes.*.quantite_autorisee' => 'quantité autorisée', 'lignes.*.quantite_anterieure' => 'quantité déjà transportée', 'piece' => 'pièce jointe'];
    }
}
