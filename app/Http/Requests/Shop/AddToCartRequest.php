<?php

namespace App\Http\Requests\Shop;

use App\Services\CartService;
use Illuminate\Foundation\Http\FormRequest;

class AddToCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:'.CartService::MAX_PER_ITEM],
            'buy_now' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['variant_id' => __('product option'), 'quantity' => __('quantity')];
    }
}
