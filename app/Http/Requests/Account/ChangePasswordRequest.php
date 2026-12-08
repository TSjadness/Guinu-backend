<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currentPassword' => ['required', 'current_password:sanctum'],
            'newPassword' => ['required', 'string', 'min:8', 'max:72', 'regex:/[A-Za-z]/', 'regex:/\d/', 'different:currentPassword', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'currentPassword.required' => 'Informe a senha atual.',
            'currentPassword.current_password' => 'Senha atual incorreta.',
            'newPassword.required' => 'Informe a nova senha.',
            'newPassword.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'newPassword.max' => 'A senha deve ter no máximo 72 caracteres.',
            'newPassword.regex' => 'A senha deve conter pelo menos uma letra e um número.',
            'newPassword.different' => 'A nova senha deve ser diferente da senha atual.',
            'newPassword.confirmed' => 'As senhas não conferem.',
        ];
    }
}
