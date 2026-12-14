<?php

namespace App\Http\Requests\Shop;

use App\Enums\CancelReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A customer cancelling their order: a listed reason, or "other" with their own words. */
class CancelOrderRequest extends FormRequest
{
    public const NOTE_MAX = 255;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::enum(CancelReason::class)->only(CancelReason::forCustomers())],
            'reason_note' => ['nullable', 'string', 'max:'.self::NOTE_MAX, Rule::requiredIf($this->input('reason') === CancelReason::Other->value)],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('cancellation reason'), 'reason_note' => __('reason')];
    }

    /** What is stored in orders.cancel_reason: the reason's value, or the customer's words for "other". */
    public function storedReason(): string
    {
        $reason = CancelReason::from($this->validated('reason'));

        return $reason === CancelReason::Other ? trim((string) $this->validated('reason_note')) : $reason->value;
    }
}
