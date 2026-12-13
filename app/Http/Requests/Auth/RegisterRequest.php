<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\CustomerFields;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** B-01 / BB-04: a buyer signs up with their account and customer profile. */
class RegisterRequest extends FormRequest
{
    use CustomerFields;

    protected function prepareForValidation(): void
    {
        $this->prepareCustomerFields();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
            ...$this->customerRules(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...$this->customerAttributes(), 'email' => 'email', 'password' => 'kata sandi'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->customerMessages(),
            // BB-05: the stock laravel-lang text ("Email sudah ada sebelumnya.") reads oddly here.
            'email.unique' => 'Email sudah terdaftar. Masuk, atau pakai email lain.',
        ];
    }

    /** @return array{name: string, email: string, password: string} */
    public function account(): array
    {
        return $this->safe()->only(['name', 'email', 'password']);
    }

    /** @return array{phone: string, business_name: ?string, regency: string, address: string} */
    public function profile(): array
    {
        return $this->safe()->only(['phone', 'business_name', 'regency', 'address']);
    }
}
