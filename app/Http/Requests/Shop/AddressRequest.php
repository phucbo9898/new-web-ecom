<?php

namespace App\Http\Requests\Shop;

use App\Support\Phone;
use App\Support\Provinces;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Address book form (also the shape checkout uses for the shipping address). */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => Phone::normalize($this->input('phone'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! Phone::isValid($value)) {
                    $fail(__('Please enter a valid Vietnamese phone number.'));
                }
            }],
            'province' => ['required', 'string', Rule::in(Provinces::ALL)],
            'ward' => ['required', 'string', 'max:100'],
            'address_line' => ['required', 'string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'recipient_name' => __('recipient name'),
            'phone' => __('phone number'),
            'province' => __('province/city'),
            'ward' => __('ward/commune'),
            'address_line' => __('street address'),
        ];
    }
}
