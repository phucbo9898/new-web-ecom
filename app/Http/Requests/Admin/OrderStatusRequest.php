<?php

namespace App\Http\Requests\Admin;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff moving an order to another status. `expected_status` is the status shown on the page, so a change
 * made by someone else in the meantime is refused instead of overwritten.
 */
class OrderStatusRequest extends FormRequest
{
    public const NOTE_MAX = 500;

    public const REASON_MAX = 255;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cancelling = $this->input('status') === OrderStatus::Cancelled->value;

        return [
            'status' => ['required', 'string', Rule::enum(OrderStatus::class)->except([OrderStatus::Pending])],
            'expected_status' => ['required', 'string', Rule::enum(OrderStatus::class)],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
            'notify_customer' => ['sometimes', 'boolean'],
            'restock' => ['sometimes', 'boolean'],
            'reason' => [Rule::requiredIf($cancelling), 'nullable', 'string', Rule::enum(CancelReason::class)->only(CancelReason::forStaff())],
            'reason_note' => ['nullable', 'string', 'max:'.self::REASON_MAX, Rule::requiredIf($cancelling && $this->input('reason') === CancelReason::Other->value)],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => 'cancellation reason', 'reason_note' => 'reason'];
    }

    public function target(): OrderStatus
    {
        return OrderStatus::from($this->validated('status'));
    }

    public function expected(): OrderStatus
    {
        return OrderStatus::from($this->validated('expected_status'));
    }

    /** What is stored in orders.cancel_reason: the reason's value, or the staff's words for "other". */
    public function cancelReason(): string
    {
        $reason = CancelReason::from($this->validated('reason'));

        return $reason === CancelReason::Other ? trim((string) $this->validated('reason_note')) : $reason->value;
    }
}
