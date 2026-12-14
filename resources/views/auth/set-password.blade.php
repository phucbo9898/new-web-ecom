{{-- Set the password of an account created at guest checkout (signed link from the order email). --}}
<x-guest-layout :title="__('Set your password')" :alternate-urls="$alternateUrls">
    <h1 class="text-lg font-semibold text-gray-900">{{ __('Set your password') }}</h1>
    <p class="mt-1 text-sm text-gray-600">
        {{ __('Choose a password for :email to follow your orders and check out faster.', ['email' => $user->email]) }}
    </p>

    <form method="POST" action="{{ $action }}" class="mt-4" data-set-password-form>
        @csrf

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autofocus autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>

        <input type="text" name="email" value="{{ $user->email }}" autocomplete="username" class="hidden" readonly>

        <div class="mt-4 flex items-center justify-end">
            <x-primary-button>{{ __('Set password') }}</x-primary-button>
        </div>
    </form>
</x-guest-layout>
