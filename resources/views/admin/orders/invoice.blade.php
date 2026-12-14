{{--
    Printable delivery note / invoice that goes in the parcel. Rendered in the order's language ($locale);
    the toolbar (hidden when printing) switches language and prints.
--}}
@php
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentStatus;
    use App\Enums\SerialStatus;

    $collect = $order->payment_method === PaymentMethod::Cod && $order->payment_status !== PaymentStatus::Paid ? $order->total : 0;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Delivery note') }} {{ $order->code }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 14mm; }
        @media print { body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; padding: 0 !important; max-width: none !important; } }
    </style>
</head>
<body class="bg-gray-100 font-sans text-gray-900 antialiased">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-4 print:hidden">
        <a href="{{ route('admin.orders.show', $order) }}" class="text-sm text-indigo-600 hover:underline">← Back to order</a>
        <div class="flex items-center gap-3 text-sm">
            <span class="text-gray-500">Language:</span>
            @foreach (config('app.supported_locales') as $lang)
                <a href="{{ route('admin.orders.invoice', [$order, 'lang' => $lang]) }}"
                   @class(['rounded px-2 py-1 font-medium uppercase', 'bg-gray-900 text-white' => $lang === $locale, 'text-gray-600 hover:bg-gray-200' => $lang !== $locale])>{{ $lang }}</a>
            @endforeach
            <button type="button" onclick="window.print()" class="rounded-md bg-indigo-600 px-4 py-2 font-medium text-white hover:bg-indigo-700">Print</button>
        </div>
    </div>

    <main class="sheet mx-auto mb-10 max-w-3xl bg-white p-10 text-sm shadow-sm">
        <header class="flex items-start justify-between gap-6 border-b-2 border-gray-900 pb-5">
            <div>
                <p class="text-xl font-bold">{{ $store['name'] }}</p>
                @if ($store['address']) <p class="mt-1 text-gray-600">{{ $store['address'] }}</p> @endif
                <p class="text-gray-600">
                    @if ($store['phone']) {{ __('Hotline') }}: {{ $store['phone'] }} @endif
                    @if ($store['email']) · {{ $store['email'] }} @endif
                </p>
            </div>
            <div class="text-right">
                <h1 class="text-lg font-bold uppercase tracking-wide">{{ __('Delivery note') }}</h1>
                <p class="mt-1 font-mono text-base font-semibold" data-invoice-code>{{ $order->code }}</p>
                <p class="text-gray-600">{{ __('Order date') }}: {{ $order->created_at->format('d/m/Y H:i') }}</p>
            </div>
        </header>

        <section class="grid grid-cols-2 gap-6 py-5">
            <div>
                <h2 class="text-xs font-semibold uppercase text-gray-500">{{ __('Ship to') }}</h2>
                <p class="mt-1 font-semibold">{{ $order->shipping_name }}</p>
                <p>{{ $order->shipping_phone }}</p>
                <p class="text-gray-700">{{ $order->shippingAddress() }}</p>
            </div>
            <div>
                <h2 class="text-xs font-semibold uppercase text-gray-500">{{ __('Payment method') }}</h2>
                <p class="mt-1">{{ $order->payment_method->label() }} · {{ $order->payment_status->label() }}</p>
                <p class="text-gray-700">{{ $order->customer_email }}</p>
                @if ($order->note)
                    <p class="mt-2"><span class="font-semibold">{{ __('Note') }}:</span> {{ $order->note }}</p>
                @endif
            </div>
        </section>

        <table class="w-full border-collapse">
            <thead>
                <tr class="border-y border-gray-300 bg-gray-50 text-left text-xs uppercase text-gray-600">
                    <th class="w-8 px-2 py-2">#</th>
                    <th class="px-2 py-2">{{ __('Product') }}</th>
                    <th class="px-2 py-2 text-center">{{ __('Qty') }}</th>
                    <th class="px-2 py-2 text-right">{{ __('Unit price') }}</th>
                    <th class="px-2 py-2 text-right">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    @php $imeis = $item->serials->whereIn('status', [SerialStatus::Reserved, SerialStatus::Sold])->pluck('serial_number'); @endphp
                    <tr class="border-b border-gray-200 align-top" data-invoice-item>
                        <td class="px-2 py-2 text-gray-500">{{ $loop->iteration }}</td>
                        <td class="px-2 py-2">
                            <p class="font-medium">{{ $item->product_name }}</p>
                            <p class="text-xs text-gray-600">
                                @if ($item->variant_name) {{ $item->variant_name }} · @endif SKU {{ $item->sku }}
                                @if ($item->warranty_months) · {{ __(':count-month warranty', ['count' => $item->warranty_months]) }} @endif
                            </p>
                            @if ($imeis->isNotEmpty())
                                <p class="font-mono text-xs">IMEI/Serial: {{ $imeis->implode(', ') }}</p>
                            @endif
                        </td>
                        <td class="px-2 py-2 text-center tabular-nums">{{ $item->quantity }}</td>
                        <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums">{{ format_vnd($item->unit_price) }}</td>
                        <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums">{{ format_vnd($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-4 flex justify-end">
            <dl class="w-72 space-y-1">
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Subtotal') }}</dt><dd class="tabular-nums">{{ format_vnd($order->subtotal) }}</dd></div>
                @if ($order->discount_amount)
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('Discount') }}</dt><dd class="tabular-nums">−{{ format_vnd($order->discount_amount) }}</dd></div>
                @endif
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Shipping fee') }}</dt><dd class="tabular-nums">{{ $order->shipping_fee ? format_vnd($order->shipping_fee) : __('Free') }}</dd></div>
                <div class="flex justify-between border-t border-gray-300 pt-1 text-base font-bold"><dt>{{ __('Total') }}</dt><dd class="tabular-nums">{{ format_vnd($order->total) }}</dd></div>
                <div class="mt-2 flex justify-between rounded border-2 border-gray-900 px-3 py-2 text-base font-bold" data-invoice-collect>
                    <dt>{{ __('Amount to collect') }}</dt><dd class="tabular-nums">{{ format_vnd($collect) }}</dd>
                </div>
            </dl>
        </div>

        <p class="mt-6 text-xs text-gray-600">{{ __('Please check the products when you receive them. Keep this note and the IMEI/serial number for warranty.') }}</p>

        <section class="mt-10 grid grid-cols-2 gap-6 text-center">
            <div>
                <p class="font-semibold">{{ __('Seller') }}</p>
                <p class="text-xs text-gray-500">({{ __('signature and full name') }})</p>
            </div>
            <div>
                <p class="font-semibold">{{ __('Recipient') }}</p>
                <p class="text-xs text-gray-500">({{ __('signature and full name') }})</p>
            </div>
        </section>
    </main>
</body>
</html>
