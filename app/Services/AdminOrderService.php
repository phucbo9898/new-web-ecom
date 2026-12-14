<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * The admin order list: search and filters from the query string. Bad filter values are dropped, never a 422.
 */
class AdminOrderService
{
    public const PER_PAGE = 20;

    /**
     * @param  array<string, mixed>  $input  the query string
     * @return array{search: string, status: ?OrderStatus, payment: ?PaymentStatus, method: ?PaymentMethod, from: ?CarbonImmutable, to: ?CarbonImmutable}
     */
    public function filters(array $input): array
    {
        $from = $this->date($input['from'] ?? null);
        $to = $this->date($input['to'] ?? null);
        if ($from && $to && $from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'search' => Str::limit(trim(is_string($input['q'] ?? null) ? $input['q'] : ''), 100, ''),
            'status' => OrderStatus::tryFrom((string) ($input['status'] ?? '')),
            'payment' => PaymentStatus::tryFrom((string) ($input['payment'] ?? '')),
            'method' => PaymentMethod::tryFrom((string) ($input['method'] ?? '')),
            'from' => $from,
            'to' => $to,
        ];
    }

    /** @param  array<string, mixed>  $filters  from filters() */
    public function list(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)
            ->with('user')
            ->withSum('items', 'quantity')
            ->withCount('items')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Orders per status with the other filters applied, for the status tabs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int> status value => count
     */
    public function countsByStatus(array $filters): array
    {
        return $this->query(['status' => null] + $filters)
            ->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($total) => (int) $total)->all();
    }

    public static function pendingCount(): int
    {
        return Order::query()->where('status', OrderStatus::Pending)->count();
    }

    /** @param  array<string, mixed>  $filters */
    private function query(array $filters): Builder
    {
        $search = $filters['search'] ?? '';

        return Order::query()
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $phone = Phone::normalize($search);

                $query->where(fn (Builder $query) => $query
                    ->where('code', 'like', '%'.addcslashes(Str::upper($search), '%_\\').'%')
                    ->orWhere('shipping_name', 'like', $like)
                    ->orWhere('customer_email', 'like', $like)
                    ->when(preg_match('/^\d{3,}$/', (string) $phone) === 1,
                        fn (Builder $query) => $query->orWhere('shipping_phone', 'like', '%'.$phone.'%')));
            })
            ->when($filters['status'] ?? null, fn (Builder $query, OrderStatus $status) => $query->where('status', $status))
            ->when($filters['payment'] ?? null, fn (Builder $query, PaymentStatus $payment) => $query->where('payment_status', $payment))
            ->when($filters['method'] ?? null, fn (Builder $query, PaymentMethod $method) => $query->where('payment_method', $method))
            ->when($filters['from'] ?? null, fn (Builder $query, CarbonImmutable $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $query, CarbonImmutable $to) => $query->where('created_at', '<=', $to->endOfDay()));
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            return $date && $date->format('Y-m-d') === $value ? $date : null;
        } catch (Throwable) {
            return null;
        }
    }
}
