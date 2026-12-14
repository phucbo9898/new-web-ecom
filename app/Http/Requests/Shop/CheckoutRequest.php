<?php

namespace App\Http\Requests\Shop;

use App\Enums\PaymentMethod;
use Illuminate\Validation\Rule;

/**
 * Checkout form. Customers pick a saved address (address_id) or type a new one (save_address);
 * guests type an email that must not belong to an account (they log in instead) and an address.
 */
class CheckoutRequest extends AddressRequest
{
    public const NOTE_MAX = 500;

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->user('web');
        $rules = [
            'payment_method' => ['required', 'string', Rule::in([PaymentMethod::Cod->value])],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
            'expected_total' => ['nullable', 'integer', 'min:0'],
        ];

        if ($user) {
            $rules['address_id'] = ['nullable', 'integer', Rule::exists('addresses', 'id')->where('user_id', $user->id)];
            $rules['save_address'] = ['sometimes', 'boolean'];
        } else {
            $rules['email'] = ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')];
            $rules['create_account'] = ['sometimes', 'boolean'];
        }

        if (! $user || ! $this->filled('address_id')) {
            $rules += collect(parent::rules())->except('is_default')->all();
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'email.unique' => __('This email already has an account. Please log in to place your order (your cart will be kept), or reset your password if you have not set one.'),
            'address_id.exists' => __('Please choose one of your saved addresses.'),
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'email' => __('email'), 'note' => __('note'), 'payment_method' => __('payment method')];
    }
}
