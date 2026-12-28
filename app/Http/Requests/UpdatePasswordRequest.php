<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Cada usuario cambia solo su contraseña; la ruta exige sesión.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // bail: si llega como lista, no se intenta comprobar contra el hash.
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            // max:72 porque bcrypt ignora lo que pase de ahí.
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', 'different:current_password', Password::defaults()],
        ];
    }
}
