<x-app-layout :title="__('My account')">
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">{{ __('My account') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto grid max-w-7xl gap-6 sm:grid-cols-3 sm:px-6 lg:px-8">
            <a href="{{ route('profile.edit') }}" class="rounded-lg bg-white p-6 shadow-sm hover:shadow">
                <p class="font-semibold">{{ __('Profile') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('Update your name, email and password.') }}</p>
            </a>
            <div class="rounded-lg bg-white p-6 shadow-sm">
                <p class="font-semibold">{{ __('My orders') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('Coming soon') }}</p>
            </div>
            <div class="rounded-lg bg-white p-6 shadow-sm">
                <p class="font-semibold">{{ __('Address book') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('Coming soon') }}</p>
            </div>
        </div>
    </div>
</x-app-layout>
