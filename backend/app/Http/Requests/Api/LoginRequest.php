<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Format kata sandi tidak valid.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->identifier() === '') {
                $validator->errors()->add('username', 'Username atau Email harus diisi.');
            }
        });
    }

    public function identifier(): string
    {
        return trim((string) ($this->input('username') ?: $this->input('email')));
    }
}
