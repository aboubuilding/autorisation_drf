<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class MotDePasseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'actuel' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    public function attributes(): array
    {
        return ['actuel' => 'mot de passe actuel', 'password' => 'nouveau mot de passe'];
    }
}
