<footer class="mt-12 border-t bg-white">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 text-sm text-gray-600 sm:grid-cols-3 sm:px-6 lg:px-8">
        <div>
            <p class="mb-2 font-semibold text-gray-900">{{ config('app.name') }}</p>
            <p>{{ __('Genuine phones, laptops & accessories') }}</p>
        </div>
        <div>
            <p class="mb-2 font-semibold text-gray-900">{{ __('Customer support') }}</p>
            <p>{{ __('Hotline') }}: {{ \App\Models\Setting::get('store_phone') }}</p>
            <p>Email: {{ \App\Models\Setting::get('store_email') }}</p>
            <p class="mt-2"><a href="{{ route('warranty') }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ __('Warranty lookup') }}</a></p>
        </div>
        <div>
            <p class="mb-2 font-semibold text-gray-900">{{ __('Address') }}</p>
            <p>{{ \App\Models\Setting::get('store_address') }}</p>
        </div>
    </div>
    <p class="border-t py-4 text-center text-xs text-gray-400">© {{ date('Y') }} {{ config('app.name') }}</p>
</footer>
