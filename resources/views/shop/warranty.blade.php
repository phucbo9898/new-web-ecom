{{--
    Warranty lookup. Expects $input (what was typed), $number (normalized), $searched, $result
    (WarrantyService::lookup(), null when unknown), $error, and $imeiTypo when something was looked up.
--}}
@php
    use App\Enums\WarrantyStatus;

    $status = $result['status'] ?? null;
    $tone = match ($status) {
        WarrantyStatus::Active => ['ring' => 'ring-green-200', 'bg' => 'bg-green-50', 'text' => 'text-green-700', 'dot' => 'bg-green-500'],
        WarrantyStatus::Expired, WarrantyStatus::Void => ['ring' => 'ring-red-200', 'bg' => 'bg-red-50', 'text' => 'text-red-700', 'dot' => 'bg-red-500'],
        default => ['ring' => 'ring-amber-200', 'bg' => 'bg-amber-50', 'text' => 'text-amber-800', 'dot' => 'bg-amber-500'],
    };
    $phone = \App\Models\Setting::get('store_phone');
    $date = fn ($value) => $value?->translatedFormat('d/m/Y');
@endphp

<x-app-layout :title="__('Warranty lookup')" :meta-description="__('Check the warranty of your device by IMEI or serial number.')" :noindex="$number !== ''">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <nav class="mb-4 text-sm text-gray-500" aria-label="{{ __('Breadcrumb') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ route('home') }}" class="hover:text-indigo-600">{{ __('Home') }}</a></li>
                <li aria-hidden="true">›</li>
                <li class="font-medium text-gray-900" aria-current="page">{{ __('Warranty lookup') }}</li>
            </ol>
        </nav>

        <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
            <div class="space-y-6">
                {{-- Search --}}
                <section class="rounded-2xl bg-white p-5 shadow-sm sm:p-8">
                    <div class="flex items-start gap-4">
                        <span class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 sm:flex">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.6-4A12 12 0 0 1 12 3a12 12 0 0 1-8.6 3A12 12 0 0 0 12 21a12 12 0 0 0 8.6-15z" /></svg>
                        </span>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">{{ __('Warranty lookup') }}</h1>
                            <p class="mt-1 text-sm text-gray-500">{{ __('Enter the IMEI or serial number printed on the box or the invoice to see the warranty of your device.') }}</p>
                        </div>
                    </div>

                    <form method="GET" action="{{ route('warranty') }}" class="mt-6" role="search">
                        <label for="imei" class="mb-1.5 block text-sm font-medium text-gray-700">{{ __('IMEI / serial number') }}</label>
                        <div class="flex flex-col gap-3 sm:flex-row">
                            <input id="imei" type="text" name="imei" value="{{ $input }}" maxlength="50" required autocomplete="off" spellcheck="false"
                                   inputmode="text" placeholder="{{ __('15-digit IMEI or serial number') }}" @if ($error) aria-invalid="true" aria-describedby="imei-error" @endif
                                   @class(['w-full rounded-xl px-4 py-3 font-mono text-base tracking-wide focus:border-indigo-500 focus:ring-indigo-500', 'border-gray-300' => ! $error, 'border-red-400' => $error])>
                            <button type="submit" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-indigo-700">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5" /></svg>
                                {{ __('Check warranty') }}
                            </button>
                        </div>
                        @if ($error)
                            <p id="imei-error" class="mt-2 text-sm text-red-600" data-warranty-error>{{ $error }}</p>
                        @endif
                    </form>
                </section>

                {{-- Result --}}
                @if ($searched && $result === null)
                    <section class="rounded-2xl bg-white p-5 shadow-sm sm:p-8" data-warranty-result="not_found">
                        <div class="flex items-start gap-4">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5M8.5 8.5l5 5m0-5-5 5" /></svg>
                            </span>
                            <div class="text-sm text-gray-600">
                                <h2 class="text-lg font-semibold text-gray-900">{{ __('No device found') }}</h2>
                                <p class="mt-1">{!! __('We could not find :number. Check the number and try again, or call us at :phone.', ['number' => '<span class="font-mono font-medium text-gray-900">'.e($number).'</span>', 'phone' => '<a href="tel:'.e(preg_replace('/\s+/', '', $phone)).'" class="font-medium text-indigo-600 hover:text-indigo-700">'.e($phone).'</a>']) !!}</p>
                                @if ($imeiTypo)
                                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-amber-800" data-imei-typo>{{ __('This does not look like a valid IMEI: one of the digits may be mistyped.') }}</p>
                                @endif
                            </div>
                        </div>
                    </section>
                @elseif ($result)
                    <section class="overflow-hidden rounded-2xl bg-white shadow-sm" data-warranty-result="{{ $status->value }}">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-8 {{ $tone['bg'] }}">
                            <p class="inline-flex items-center gap-2 text-base font-bold {{ $tone['text'] }}">
                                <span class="h-2.5 w-2.5 rounded-full {{ $tone['dot'] }}"></span>
                                {{ $status->label() }}
                            </p>
                            <p class="font-mono text-sm text-gray-600">{{ $result['serial'] }}</p>
                        </div>

                        <div class="p-5 sm:p-8">
                            <div class="flex items-center gap-4">
                                <span class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gray-50">
                                    @if ($result['image'])
                                        <img src="{{ $result['image'] }}" alt="{{ $result['product'] }}" class="h-full w-full object-contain">
                                    @else
                                        <svg class="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    @if ($result['url'])
                                        <a href="{{ $result['url'] }}" class="text-lg font-semibold text-gray-900 hover:text-indigo-600">{{ $result['product'] }}</a>
                                    @else
                                        <p class="text-lg font-semibold text-gray-900">{{ $result['product'] }}</p>
                                    @endif
                                    @if ($result['variant'])
                                        <p class="text-sm text-gray-500">{{ $result['variant'] }}</p>
                                    @endif
                                </div>
                            </div>

                            @if (in_array($status, [WarrantyStatus::Active, WarrantyStatus::Expired, WarrantyStatus::None], true))
                                <dl class="mt-6 grid gap-4 rounded-xl border border-gray-100 p-4 text-sm sm:grid-cols-3">
                                    <div>
                                        <dt class="text-gray-500">{{ __('Purchase date') }}</dt>
                                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $date($result['soldAt']) ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-500">{{ __('Warranty period') }}</dt>
                                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $result['months'] ? trans_choice(':count month|:count months', $result['months'], ['count' => $result['months']]) : __('None') }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-gray-500">{{ $status === WarrantyStatus::Expired ? __('Expired on') : __('Valid until') }}</dt>
                                        <dd class="mt-0.5 font-semibold {{ $status === WarrantyStatus::Expired ? 'text-red-600' : 'text-gray-900' }}">{{ $date($result['expiresAt']) ?? '—' }}</dd>
                                    </div>
                                </dl>

                                @if ($status === WarrantyStatus::Active)
                                    <div class="mt-5" data-days-left="{{ $result['daysLeft'] }}">
                                        <div class="mb-1.5 flex items-center justify-between text-sm">
                                            <span class="font-medium text-green-700">{{ trans_choice(':count day left|:count days left', $result['daysLeft'], ['count' => $result['daysLeft']]) }}</span>
                                            <span class="text-gray-400">{{ $result['elapsedPercent'] }}%</span>
                                        </div>
                                        <div class="h-2 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $result['elapsedPercent'] }}" aria-label="{{ __('Warranty time used') }}">
                                            <div class="h-full rounded-full bg-green-500" style="width: {{ $result['elapsedPercent'] }}%"></div>
                                        </div>
                                    </div>
                                @elseif ($status === WarrantyStatus::Expired)
                                    <p class="mt-5 text-sm text-gray-600">{{ __('The warranty of this device has ended. We can still repair it for a fee: call us at :phone.', ['phone' => $phone]) }}</p>
                                @else
                                    <p class="mt-5 text-sm text-gray-600">{{ __('This device was sold without a warranty.') }}</p>
                                @endif
                            @elseif ($status === WarrantyStatus::NotActivated)
                                <p class="mt-6 rounded-xl {{ $tone['bg'] }} px-4 py-3 text-sm {{ $tone['text'] }}">{{ __('The warranty starts when the device is delivered to you. If you have already received it, call us at :phone.', ['phone' => $phone]) }}</p>
                            @else
                                <p class="mt-6 rounded-xl {{ $tone['bg'] }} px-4 py-3 text-sm {{ $tone['text'] }}">{{ __('This device was returned to the store, so its warranty no longer applies. Call us at :phone if you think this is a mistake.', ['phone' => $phone]) }}</p>
                            @endif
                        </div>
                    </section>
                @endif
            </div>

            {{-- Help --}}
            <aside class="space-y-4 text-sm">
                <section class="rounded-2xl bg-white p-5 shadow-sm">
                    <h2 class="mb-3 font-semibold text-gray-900">{{ __('Where to find the number') }}</h2>
                    <ul class="space-y-3 text-gray-600">
                        <li class="flex gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-bold text-indigo-600">1</span>
                            <span>{!! __('Phones: dial :code to show the IMEI.', ['code' => '<span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono font-semibold text-gray-900">*#06#</span>']) !!}</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-bold text-indigo-600">2</span>
                            <span>{{ __('Laptops and tablets: the serial number is on the label under the device or in Settings › About.') }}</span>
                        </li>
                        <li class="flex gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-bold text-indigo-600">3</span>
                            <span>{{ __('It is also printed on the box and on your invoice.') }}</span>
                        </li>
                    </ul>
                </section>
                <section class="rounded-2xl bg-white p-5 shadow-sm">
                    <h2 class="mb-3 font-semibold text-gray-900">{{ __('Good to know') }}</h2>
                    <ul class="list-disc space-y-2 pl-5 text-gray-600">
                        <li>{{ __('The warranty starts on the day the device is delivered to you.') }}</li>
                        <li>{{ __('Accessories without an IMEI or serial number are covered by your invoice.') }}</li>
                        <li>{{ __('Bring the device and its invoice when you come for a warranty repair.') }}</li>
                    </ul>
                    @if ($phone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $phone) }}" class="mt-4 flex items-center gap-3 rounded-xl bg-indigo-50 px-4 py-3 font-semibold text-indigo-700 hover:bg-indigo-100">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.3a1 1 0 0 1 .9.7l1.5 4.5a1 1 0 0 1-.5 1.2l-2.3 1.1a11 11 0 0 0 5.5 5.5l1.1-2.3a1 1 0 0 1 1.2-.5l4.5 1.5a1 1 0 0 1 .7.9V19a2 2 0 0 1-2 2h-1C9.7 21 3 14.3 3 6V5z" /></svg>
                            {{ __('Hotline') }}: {{ $phone }}
                        </a>
                    @endif
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
