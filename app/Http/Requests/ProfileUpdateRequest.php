<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\CustomerFields;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Profile page. Admins edit name and email; buyers also edit their customer
 * profile (B-01): phone, business name, regency and address.
 */
class ProfileUpdateRequest extends FormRequest
{
    use CustomerFields;

    protected function prepareForValidation(): void
    {
        $this->prepareCustomerFields();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
        ];

        if ($user->isBuyer()) {
            $rules += $this->customerRules($user->customer?->regency);
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return $this->customerAttributes();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->customerMessages();
    }

    /** @return array{name: string, email: string} */
    public function account(): array
    {
        return $this->safe()->only(['name', 'email']);
    }

    /** @return array<string, mixed> Customer fields; empty for an admin. */
    public function profile(): array
    {
        return $this->user()->isBuyer()
            ? $this->safe()->only(['phone', 'business_name', 'regency', 'address'])
            : [];
    }
}
