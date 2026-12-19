<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConnexionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'email'], 'password' => ['required', 'string']];
    }

    public function attributes(): array
    {
        return ['email' => 'adresse e-mail', 'password' => 'mot de passe'];
    }
}
