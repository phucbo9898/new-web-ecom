{{--
    Shipping address fields (recipient, phone, province, ward, street), filled from old() input or $address.
    Shared by the address book form and checkout.
--}}
@props(['address' => null])
@php
    $value = fn (string $field) => old($field, $address?->{$field});
    $input = 'mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <x-input-label for="recipient_name" :value="__('Recipient name')" />
        <input id="recipient_name" name="recipient_name" type="text" value="{{ $value('recipient_name') }}" required maxlength="100" autocomplete="name"
               class="{{ $input }}" @error('recipient_name') aria-invalid="true" @enderror>
        <x-input-error class="mt-1" :messages="$errors->get('recipient_name')" />
    </div>
    <div>
        <x-input-label for="phone" :value="__('Phone number')" />
        <input id="phone" name="phone" type="tel" value="{{ $value('phone') }}" required maxlength="20" autocomplete="tel" inputmode="tel" placeholder="0901 234 567"
               class="{{ $input }}" @error('phone') aria-invalid="true" @enderror>
        <x-input-error class="mt-1" :messages="$errors->get('phone')" />
    </div>
    <div>
        <x-input-label for="province" :value="__('Province/City')" />
        <select id="province" name="province" required class="{{ $input }}" @error('province') aria-invalid="true" @enderror>
            <option value="">{{ __('Choose a province/city') }}</option>
            @foreach (\App\Support\Provinces::ALL as $province)
                <option value="{{ $province }}" @selected($value('province') === $province)>{{ $province }}</option>
            @endforeach
        </select>
        <x-input-error class="mt-1" :messages="$errors->get('province')" />
    </div>
    <div>
        <x-input-label for="ward" :value="__('Ward/Commune')" />
        <input id="ward" name="ward" type="text" value="{{ $value('ward') }}" required maxlength="100" placeholder="{{ __('e.g. Sai Gon Ward') }}"
               class="{{ $input }}" @error('ward') aria-invalid="true" @enderror>
        <x-input-error class="mt-1" :messages="$errors->get('ward')" />
    </div>
    <div class="sm:col-span-2">
        <x-input-label for="address_line" :value="__('Street address')" />
        <input id="address_line" name="address_line" type="text" value="{{ $value('address_line') }}" required maxlength="255" autocomplete="street-address"
               placeholder="{{ __('House number, street, building...') }}" class="{{ $input }}" @error('address_line') aria-invalid="true" @enderror>
        <x-input-error class="mt-1" :messages="$errors->get('address_line')" />
    </div>
</div>
