<?php

namespace App\Http\Requests\Shop;

use App\Services\CartService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> 0 removes the line. */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:0', 'max:'.CartService::MAX_PER_ITEM],
        ];
    }

    public function attributes(): array
    {
        return ['quantity' => __('quantity')];
    }
}
