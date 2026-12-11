<nav x-data="{ open: false }" class="border-b border-gray-100 bg-white">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            {{-- Logo --}}
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2 font-semibold text-gray-900">
                <x-application-logo class="block h-8 w-auto fill-current text-indigo-600" />
                <span class="hidden sm:inline">{{ config('app.name') }}</span>
            </a>

            {{-- Search (results page arrives in phase 2) --}}
            <form action="{{ route('home') }}" method="GET" class="hidden flex-1 md:block">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search phones, laptops, accessories...') }}"
                       class="w-full max-w-lg rounded-full border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </form>

            <div class="hidden items-center gap-2 sm:flex">
                <x-shop.language-switcher :alternate-urls="$alternateUrls ?? null" />

                <span class="px-2 py-2 text-sm text-gray-600" title="{{ __('Cart') }}">🛒 {{ __('Cart') }}</span>

                @auth
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button class="inline-flex items-center rounded-md px-3 py-2 text-sm font-medium text-gray-600 hover:text-gray-900">
                                {{ Auth::user()->name }}
                                <svg class="ms-1 h-4 w-4 fill-current" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </button>
                        </x-slot>
                        <x-slot name="content">
                            <x-dropdown-link :href="route('dashboard')">{{ __('My account') }}</x-dropdown-link>
                            <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                    {{ __('Log Out') }}
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                @else
                    <a href="{{ route('login') }}" class="px-2 py-2 text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('Log in') }}</a>
                    <a href="{{ route('register') }}" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ __('Register') }}</a>
                @endauth
            </div>

            {{-- Hamburger --}}
            <button @click="open = ! open" class="rounded-md p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-500 sm:hidden" aria-label="Menu">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    {{-- Mobile menu --}}
    <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t sm:hidden">
        <div class="space-y-1 py-2">
            <x-responsive-nav-link :href="route('home')" :active="route_is('home')">{{ __('Home') }}</x-responsive-nav-link>
            @auth
                <x-responsive-nav-link :href="route('dashboard')" :active="route_is('dashboard')">{{ __('My account') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('profile.edit')">{{ __('Profile') }}</x-responsive-nav-link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('Log Out') }}</x-responsive-nav-link>
                </form>
            @else
                <x-responsive-nav-link :href="route('login')">{{ __('Log in') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('register')">{{ __('Register') }}</x-responsive-nav-link>
            @endauth
        </div>
        <div class="flex gap-4 border-t px-4 py-3 text-sm">
            @foreach (config('app.supported_locales') as $locale)
                <a href="{{ ($alternateUrls ?? [])[$locale] ?? current_url_for_locale($locale) }}" @class(['font-semibold' => $locale === app()->getLocale()])>{{ strtoupper($locale) }}</a>
            @endforeach
        </div>
    </div>
</nav>
