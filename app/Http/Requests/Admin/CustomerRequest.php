<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\CustomerFields;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

/** Admin create/edit customer (A-02). Route access is already admin-only. */
class CustomerRequest extends FormRequest
{
    use CustomerFields;

    protected function prepareForValidation(): void
    {
        $this->prepareCustomerFields();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'name' => ['required', 'string', 'max:255'],
            ...$this->customerRules($customer instanceof Customer ? $customer->regency : null),
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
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
}
