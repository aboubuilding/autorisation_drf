<?php

namespace App\Http\Requests;

use App\Support\Referentiels;
use Illuminate\Foundation\Http\FormRequest;

/** Règles issues de la définition du référentiel visé par la route. */
class ReferentielRequest extends FormRequest
{
    private function definition(): array
    {
        return Referentiels::get($this->route('ressource'));
    }

    public function authorize(): bool
    {
        return $this->user()->can($this->definition()['capacite']);
    }

    public function rules(): array
    {
        return $this->definition()['regles']($this->route('id'));
    }

    public function attributes(): array
    {
        $noms = collect($this->definition()['champs']())->mapWithKeys(fn ($c) => [$c[0] => mb_strtolower($c[1])])->all();

        return $noms + ['password' => 'mot de passe'];
    }
}
