<x-shop.account-layout :title="__('Address book')">
    <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-gray-900">{{ __('Address book') }}</h1>
                <p class="mt-1 text-sm text-gray-500">{{ __('Saved addresses fill in the shipping details at checkout.') }}</p>
            </div>
            @if ($canAdd)
                <a href="{{ route('addresses.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700" data-add-address>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    {{ __('Add address') }}
                </a>
            @else
                <span class="text-sm text-gray-500">{{ __('You can save up to :max addresses. Delete one to add another.', ['max' => \App\Services\AddressService::MAX_PER_USER]) }}</span>
            @endif
        </div>

        @if ($addresses->isEmpty())
            <div class="mt-6 flex flex-col items-center rounded-xl border-2 border-dashed border-gray-200 px-6 py-12 text-center" data-addresses-empty>
                <svg class="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z" /></svg>
                <p class="mt-3 font-medium text-gray-900">{{ __('You have no saved addresses yet.') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('Add one to check out faster.') }}</p>
            </div>
        @else
            <ul class="mt-6 grid gap-4 md:grid-cols-2" data-addresses>
                @foreach ($addresses as $address)
                    <li @class(['flex flex-col rounded-xl border p-4', 'border-indigo-300 bg-indigo-50/40' => $address->is_default, 'border-gray-200' => ! $address->is_default]) data-address="{{ $address->id }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900">{{ $address->recipient_name }}</p>
                                <p class="text-sm text-gray-600">{{ $address->phone }}</p>
                            </div>
                            @if ($address->is_default)
                                <span class="shrink-0 rounded-full bg-indigo-600 px-2.5 py-0.5 text-xs font-semibold text-white" data-default-badge>{{ __('Default') }}</span>
                            @endif
                        </div>
                        <p class="mt-2 flex-1 text-sm text-gray-700">{{ $address->fullAddress() }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-sm">
                            <a href="{{ route('addresses.edit', $address->id) }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ __('Edit') }}</a>
                            @unless ($address->is_default)
                                <form method="POST" action="{{ route('addresses.default', $address->id) }}">
                                    @csrf
                                    <button type="submit" class="font-medium text-gray-600 hover:text-gray-900">{{ __('Set as default') }}</button>
                                </form>
                            @endunless
                            <form method="POST" action="{{ route('addresses.destroy', $address->id) }}" class="ml-auto" x-data
                                  @submit="if (! confirm(@js(__('Delete this address?')))) $event.preventDefault()">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="font-medium text-gray-500 hover:text-red-600">{{ __('Delete') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-shop.account-layout>
