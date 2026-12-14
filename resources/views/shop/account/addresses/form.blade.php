@php $editing = $address->exists; @endphp

<x-shop.account-layout :title="$editing ? __('Edit address') : __('Add address')">
    <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <a href="{{ route('addresses.index') }}" class="text-sm font-medium text-gray-500 hover:text-indigo-600">← {{ __('Address book') }}</a>
        <h1 class="mt-2 text-xl font-bold text-gray-900">{{ $editing ? __('Edit address') : __('Add address') }}</h1>

        <form method="POST" action="{{ $editing ? route('addresses.update', $address->id) : route('addresses.store') }}" class="mt-6 max-w-2xl space-y-5" data-address-form>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <x-shop.address-fields :address="$address" />

            @if ($editing && $address->is_default)
                <p class="text-sm text-gray-500">{{ __('This is your default address.') }}</p>
            @else
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="is_default" value="0">
                    <input type="checkbox" name="is_default" value="1" @checked(old('is_default')) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    {{ __('Set as default address') }}
                </label>
            @endif

            <div class="flex items-center gap-3">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">{{ __('Save address') }}</button>
                <a href="{{ route('addresses.index') }}" class="text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-shop.account-layout>
