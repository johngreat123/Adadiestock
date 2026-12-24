<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function identifier(): string
    {
        return trim((string) ($this->validated('login') ?? $this->validated('email')));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['login.required_without' => 'Enter your email or phone number.', 'email.required_without' => 'Enter your email or phone number.'];
    }

    public function rules(): array
    {
        return [
            // One box: email address or phone number. "email" is still accepted from older app versions.
            'login' => ['required_without:email', 'nullable', 'string', 'max:255'],
            'email' => ['required_without:login', 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
