@php
    use App\Enums\CancelReason;
    use App\Enums\OrderStatus;
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentStatus;
    use App\Enums\SerialStatus;
    use App\Http\Requests\Admin\OrderStatusRequest;
    use App\Models\Admin;
    use App\Models\User;

    $canManage = auth('admin')->user()->can('orders.manage');
    $canCatalog = auth('admin')->user()->can('catalog.manage');
    $transitions = $canManage ? $order->status->allowedTransitions() : [];
    $actions = [
        'confirmed' => ['Confirm order', 'You have reached the customer and the order will be prepared.', 'bg-indigo-600 hover:bg-indigo-700 text-white'],
        'shipping' => ['Mark as shipped', 'The reserved IMEIs are marked sold and their warranty starts today.', 'bg-indigo-600 hover:bg-indigo-700 text-white'],
        'completed' => ['Mark as delivered', 'The customer has the order.'.($order->payment_method === PaymentMethod::Cod ? ' The cash on delivery is recorded as paid.' : ''), 'bg-green-600 hover:bg-green-700 text-white'],
        'cancelled' => ['Cancel order', 'Every unit goes back in stock, shipped IMEIs included.', 'border border-red-200 bg-white text-red-600 hover:bg-red-50'],
        'refunded' => ['Refund', 'The customer returned the order. Shipped IMEIs become “Returned” for the warehouse to check; the payment is marked refunded.', 'border border-purple-200 bg-white text-purple-700 hover:bg-purple-50'],
    ];
    $hasStockLines = $order->items->contains(fn ($item) => $item->product_variant_id && $item->serials->isEmpty());
    $serialBadge = [
        'in_stock' => 'bg-green-50 text-green-700 ring-green-600/20',
        'reserved' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'sold' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'returned' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'defective' => 'bg-red-50 text-red-700 ring-red-600/20',
    ];
    $shippingFields = ['recipient_name', 'phone', 'province', 'ward', 'address_line'];
    $editingShipping = $errors->hasAny($shippingFields);
    $address = (object) [
        'recipient_name' => $order->shipping_name, 'phone' => $order->shipping_phone, 'province' => $order->shipping_province,
        'ward' => $order->shipping_ward, 'address_line' => $order->shipping_address_line,
    ];
    $who = function ($history) {
        return match (true) {
            $history->changedBy instanceof Admin => $history->changedBy->name.' (staff)',
            $history->changedBy instanceof User => 'Customer',
            $history->changed_by_type !== null => 'Deleted account',
            $history->from_status === null => 'Guest customer',
            default => 'System',
        };
    };
    $card = 'rounded-lg border border-gray-200 bg-white shadow-sm';
@endphp
<x-admin.layout :title="'Order '.$order->code">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('admin.orders.index') }}" class="text-sm text-indigo-600 hover:underline">← All orders</a>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h2 class="font-mono text-2xl font-bold text-gray-900">{{ $order->code }}</h2>
                <x-shop.order-status :status="$order->status" />
                <x-admin.payment-status :status="$order->payment_status" />
            </div>
            <p class="mt-1 text-sm text-gray-500">
                Placed {{ $order->created_at->format('d/m/Y H:i') }} · {{ $order->unitCount() }} {{ Str::plural('unit', $order->unitCount()) }} · Customer language: {{ strtoupper($order->locale) }}
            </p>
        </div>
        <a href="{{ route('admin.orders.invoice', $order) }}" target="_blank"
           class="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5 2.75C5 1.784 5.784 1 6.75 1h6.5c.966 0 1.75.784 1.75 1.75v3.552c.377.046.752.097 1.126.153A2.212 2.212 0 0 1 18 8.653v4.097A2.25 2.25 0 0 1 15.75 15h-.241l.305 1.984A1.75 1.75 0 0 1 14.084 19H5.915a1.75 1.75 0 0 1-1.73-2.016L4.492 15H4.25A2.25 2.25 0 0 1 2 12.75V8.653c0-1.082.775-2.034 1.874-2.198.374-.056.75-.107 1.127-.153L5 6.25v-3.5Zm8.5 3.397a41.533 41.533 0 0 0-7 0V2.75a.25.25 0 0 1 .25-.25h6.5a.25.25 0 0 1 .25.25v3.397ZM6.608 12.5a.25.25 0 0 0-.247.212l-.693 4.5a.25.25 0 0 0 .247.288h8.17a.25.25 0 0 0 .246-.288l-.692-4.5a.25.25 0 0 0-.247-.212H6.608Z" clip-rule="evenodd"/></svg>
            Print delivery note
        </a>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Items --}}
            <section class="{{ $card }}">
                <h3 class="border-b border-gray-200 px-5 py-4 text-base font-semibold">Items</h3>
                <ul class="divide-y divide-gray-100">
                    @foreach ($order->items as $item)
                        @php $image = $item->product?->getFirstMediaUrl('images', 'thumb'); @endphp
                        <li class="px-5 py-4" data-order-item="{{ $item->sku }}">
                            <div class="flex gap-4">
                                @if ($image)
                                    <img src="{{ $image }}" alt="" class="h-14 w-14 shrink-0 rounded-md border border-gray-200 bg-white object-contain">
                                @else
                                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-md bg-gray-100 text-[10px] text-gray-400">No image</span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-4">
                                        <div class="min-w-0">
                                            @if ($canCatalog && $item->product && ! $item->product->trashed())
                                                <a href="{{ route('admin.products.edit', $item->product) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $item->product_name }}</a>
                                            @else
                                                <p class="font-medium text-gray-900">{{ $item->product_name }}</p>
                                            @endif
                                            <p class="text-xs text-gray-500">
                                                @if ($item->variant_name) {{ $item->variant_name }} · @endif
                                                <span class="break-all font-mono">{{ $item->sku }}</span>
                                                · {{ $item->warranty_months ? $item->warranty_months.'-month warranty' : 'No warranty' }}
                                                @unless ($item->product_variant_id) · <span class="text-red-600">variant deleted</span> @endunless
                                            </p>
                                        </div>
                                        <div class="shrink-0 text-right text-sm">
                                            <p class="font-semibold tabular-nums">{{ format_vnd($item->line_total) }}</p>
                                            <p class="text-xs text-gray-500 tabular-nums">{{ $item->quantity }} × {{ format_vnd($item->unit_price) }}</p>
                                        </div>
                                    </div>

                                    @if ($item->serials->isNotEmpty())
                                        <ul class="mt-3 space-y-2" aria-label="IMEIs">
                                            @foreach ($item->serials as $serial)
                                                @php $swappableHere = $canManage && $serial->status === SerialStatus::Reserved && $order->shippingIsEditable(); @endphp
                                                <li class="flex flex-wrap items-center gap-2 text-sm" x-data="{ swapping: @js($errors->swap->any() && old('serial_id') == $serial->id) }" data-serial="{{ $serial->serial_number }}">
                                                    <span class="font-mono text-gray-900">{{ $serial->serial_number }}</span>
                                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $serialBadge[$serial->status->value] }}">{{ $serial->status->label() }}</span>
                                                    @if ($serial->warranty_expires_at)
                                                        <span class="text-xs text-gray-500">warranty until {{ $serial->warranty_expires_at->format('d/m/Y') }}</span>
                                                    @endif
                                                    @if ($swappableHere)
                                                        <button type="button" x-show="! swapping" @click="swapping = true; $nextTick(() => $refs.number.focus())"
                                                                class="text-xs font-medium text-indigo-600 hover:underline">Change IMEI</button>
                                                        <form method="POST" action="{{ route('admin.orders.serials.swap', [$order, $serial]) }}" x-show="swapping" x-cloak
                                                              class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                                                            @csrf @method('PATCH')
                                                            <input type="hidden" name="serial_id" value="{{ $serial->id }}">
                                                            <input type="text" name="serial_number" x-ref="number" list="instock-{{ $item->id }}" placeholder="Scan or type the IMEI"
                                                                   value="{{ old('serial_id') == $serial->id ? old('serial_number') : '' }}" maxlength="40" autocomplete="off"
                                                                   class="w-56 rounded-md border-gray-300 py-1.5 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                            <button class="rounded-md bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Use this unit</button>
                                                            <button type="button" @click="swapping = false" class="text-xs text-gray-500 hover:text-gray-900">Cancel</button>
                                                            @if (old('serial_id') == $serial->id)
                                                                @error('serial_number', 'swap') <p class="w-full text-xs text-red-600">{{ $message }}</p> @enderror
                                                            @endif
                                                        </form>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($canManage && ($options = $swappable->get($item->product_variant_id)))
                                            <datalist id="instock-{{ $item->id }}">
                                                @foreach ($options as $number) <option value="{{ $number }}"> @endforeach
                                            </datalist>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <dl class="space-y-2 border-t border-gray-200 px-5 py-4 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Subtotal</dt><dd class="tabular-nums">{{ format_vnd($order->subtotal) }}</dd></div>
                    @if ($order->discount_amount)
                        <div class="flex justify-between"><dt class="text-gray-500">Discount @if ($order->coupon_code) ({{ $order->coupon_code }}) @endif</dt><dd class="tabular-nums text-green-700">−{{ format_vnd($order->discount_amount) }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-gray-500">Shipping</dt><dd class="tabular-nums">{{ $order->shipping_fee ? format_vnd($order->shipping_fee) : 'Free' }}</dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-2 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums" data-order-total>{{ format_vnd($order->total) }}</dd></div>
                </dl>
            </section>

            {{-- Status history --}}
            <section class="{{ $card }}">
                <h3 class="border-b border-gray-200 px-5 py-4 text-base font-semibold">History</h3>
                <ol class="space-y-4 px-5 py-4">
                    @foreach ($order->statusHistories as $history)
                        <li class="flex gap-3 text-sm" data-history="{{ $history->to_status->value }}">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $loop->first ? 'bg-indigo-500' : 'bg-gray-300' }}"></span>
                            <div class="min-w-0">
                                <p class="text-gray-900">
                                    @if ($history->from_status)
                                        {{ $history->from_status->label() }} → <span class="font-medium">{{ $history->to_status->label() }}</span>
                                    @else
                                        <span class="font-medium">Order placed</span>
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">{{ $history->created_at->format('d/m/Y H:i') }} · {{ $who($history) }}</p>
                                @if ($history->note && ($history->from_status || $history->note !== 'Order placed'))
                                    <p class="mt-1 rounded-md bg-gray-50 px-3 py-2 text-gray-700">{{ CancelReason::tryFrom($history->note)?->label() ?? $history->note }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <div class="space-y-6">
            {{-- Status actions --}}
            @if ($transitions)
                <section class="{{ $card }} p-5" x-data="{ target: @js(old('status')), reason: @js(old('reason')) }" data-status-actions>
                    <h3 class="text-base font-semibold">Update status</h3>
                    <div class="mt-3 flex flex-wrap gap-2" x-show="! target">
                        @foreach ($transitions as $to)
                            <button type="button" @click="target = @js($to->value)" data-action="{{ $to->value }}"
                                    class="rounded-md px-3 py-2 text-sm font-medium shadow-sm {{ $actions[$to->value][2] }}">{{ $actions[$to->value][0] }}</button>
                        @endforeach
                    </div>

                    <form method="POST" action="{{ route('admin.orders.status', $order) }}" x-show="target" x-cloak class="mt-3 space-y-4">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" :value="target">
                        <input type="hidden" name="expected_status" value="{{ $order->status->value }}">

                        @foreach ($transitions as $to)
                            <div x-show="target === @js($to->value)" class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-600">
                                <p class="font-medium text-gray-900">{{ $actions[$to->value][0] }}</p>
                                <p class="mt-0.5">{{ $actions[$to->value][1] }}</p>
                            </div>
                        @endforeach

                        <template x-if="target === 'cancelled'">
                            <div class="space-y-3">
                                <div>
                                    <label for="reason" class="mb-1 block text-sm font-medium text-gray-700">Reason <span class="font-normal text-gray-400">(shown to the customer)</span></label>
                                    <select id="reason" name="reason" x-model="reason" required class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        <option value="">Choose a reason</option>
                                        @foreach (CancelReason::options(CancelReason::forStaff()) as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('reason') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div x-show="reason === 'other'">
                                    <label for="reason_note" class="mb-1 block text-sm font-medium text-gray-700">Reason for the customer</label>
                                    <input id="reason_note" name="reason_note" type="text" value="{{ old('reason_note') }}" maxlength="{{ OrderStatusRequest::REASON_MAX }}"
                                           class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @error('reason_note') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </template>

                        @if ($hasStockLines)
                            <label x-show="target === 'refunded'" class="flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="restock" value="1" @checked(old('restock', true)) class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span>Put the returned products without IMEI back in stock</span>
                            </label>
                        @endif

                        <div>
                            <label for="note" class="mb-1 block text-sm font-medium text-gray-700">Internal note <span class="font-normal text-gray-400">(optional, staff only)</span></label>
                            <textarea id="note" name="note" rows="2" maxlength="{{ OrderStatusRequest::NOTE_MAX }}"
                                      class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('note') }}</textarea>
                            @error('note') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>

                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="notify_customer" value="1" @checked(old('notify_customer', ! session()->hasOldInput())) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Email the customer ({{ $order->customer_email }})
                        </label>

                        <div class="flex items-center gap-3">
                            <button class="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700" data-submit-status>Save</button>
                            <button type="button" @click="target = null" class="text-sm text-gray-500 hover:text-gray-900">Back</button>
                        </div>
                    </form>
                </section>
            @elseif ($order->status === OrderStatus::Cancelled || $order->status === OrderStatus::Refunded)
                <section class="{{ $card }} p-5 text-sm text-gray-600">This order is {{ strtolower($order->status->label()) }}; its status can no longer change.</section>
            @endif

            @if ($order->status === OrderStatus::Cancelled)
                <section class="rounded-lg border border-red-100 bg-red-50 p-5 text-sm" data-cancelled>
                    <p class="font-medium text-red-800">Cancelled {{ $order->cancelled_at?->format('d/m/Y H:i') }}</p>
                    @if ($order->cancel_reason)
                        <p class="mt-1 text-red-700">Reason: {{ $order->cancelReasonLabel() }}</p>
                    @endif
                </section>
            @endif

            {{-- Customer --}}
            <section class="{{ $card }} p-5 text-sm">
                <h3 class="text-base font-semibold">Customer</h3>
                <p class="mt-3 font-medium text-gray-900">{{ $order->user?->name ?? $order->shipping_name }}</p>
                <p class="text-gray-600"><a href="mailto:{{ $order->customer_email }}" class="hover:text-indigo-600">{{ $order->customer_email }}</a></p>
                <p class="mt-2 text-xs text-gray-500">
                    @if ($order->user)
                        Account since {{ $order->user->created_at->format('d/m/Y') }}
                    @else
                        Guest checkout (no account)
                    @endif
                    · {{ $customerOrders }} {{ Str::plural('order', $customerOrders) }} with this email
                </p>
            </section>

            {{-- Shipping --}}
            <section class="{{ $card }} p-5 text-sm" x-data="{ editing: @js($editingShipping) }">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold">Shipping</h3>
                    @if ($canManage && $order->shippingIsEditable())
                        <button type="button" x-show="! editing" @click="editing = true" class="text-sm font-medium text-indigo-600 hover:underline" data-edit-shipping>Edit</button>
                    @endif
                </div>
                <div x-show="! editing" class="mt-3" data-shipping>
                    <p class="font-medium text-gray-900">{{ $order->shipping_name }}</p>
                    <p class="text-gray-600"><a href="tel:{{ $order->shipping_phone }}" class="hover:text-indigo-600">{{ $order->shipping_phone }}</a></p>
                    <p class="mt-1 text-gray-600">{{ $order->shippingAddress() }}</p>
                </div>
                @if ($canManage && $order->shippingIsEditable())
                    <form method="POST" action="{{ route('admin.orders.shipping', $order) }}" x-show="editing" x-cloak class="mt-3 space-y-4">
                        @csrf @method('PATCH')
                        <x-shop.address-fields :address="$address" />
                        <div class="flex items-center gap-3">
                            <button class="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">Save address</button>
                            <button type="button" @click="editing = false" class="text-sm text-gray-500 hover:text-gray-900">Cancel</button>
                        </div>
                    </form>
                @endif
            </section>

            {{-- Payment --}}
            <section class="{{ $card }} p-5 text-sm">
                <h3 class="text-base font-semibold">Payment</h3>
                <dl class="mt-3 space-y-1.5">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Method</dt><dd>{{ $order->payment_method->label() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Status</dt><dd><x-admin.payment-status :status="$order->payment_status" /></dd></div>
                    @if ($order->paid_at)
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Paid</dt><dd>{{ $order->paid_at->format('d/m/Y H:i') }}</dd></div>
                    @endif
                    @if ($order->payment_method === PaymentMethod::Cod && $order->payment_status === PaymentStatus::Unpaid && ! in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded], true))
                        <div class="flex justify-between gap-3 border-t border-gray-100 pt-1.5 font-medium"><dt>To collect on delivery</dt><dd class="tabular-nums">{{ format_vnd($order->total) }}</dd></div>
                    @endif
                </dl>
            </section>

            @if ($order->note)
                <section class="rounded-lg border border-amber-100 bg-amber-50 p-5 text-sm">
                    <h3 class="font-semibold text-amber-900">Customer note</h3>
                    <p class="mt-1 whitespace-pre-line text-amber-800">{{ $order->note }}</p>
                </section>
            @endif
        </div>
    </div>
</x-admin.layout>
