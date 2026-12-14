<nav x-data="{ open: false }" class="border-b border-gray-100 bg-white">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            {{-- Logo --}}
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2 font-semibold text-gray-900">
                <x-application-logo class="block h-8 w-auto fill-current text-indigo-600" />
                <span class="hidden sm:inline">{{ config('app.name') }}</span>
            </a>

            {{-- Search --}}
            <form action="{{ route('search') }}" method="GET" role="search" class="hidden flex-1 md:block">
                <div class="relative max-w-lg">
                    <input type="search" name="q" value="{{ route_is('search') ? request('q') : '' }}" maxlength="100"
                           placeholder="{{ __('Search phones, laptops, accessories...') }}" aria-label="{{ __('Search') }}"
                           class="w-full rounded-full border-gray-300 pl-4 pr-10 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <button type="submit" class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-indigo-600" aria-label="{{ __('Search') }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5" /></svg>
                    </button>
                </div>
            </form>

            <div class="hidden items-center gap-2 sm:flex">
                <x-shop.language-switcher :alternate-urls="$alternateUrls ?? null" />

                <a href="{{ route('compare.index') }}" class="relative inline-flex items-center gap-1.5 px-2 py-2 text-sm font-medium text-gray-600 hover:text-indigo-600" data-compare-link>
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h6v14H4zM14 5h6v14h-6zM12 3v18" /></svg>
                    {{ __('Compare') }}
                    <span x-show="$store.compare.items.length" x-text="$store.compare.items.length" @if (empty($compareItems)) style="display: none" @endif
                          class="rounded-full bg-indigo-600 px-1.5 text-xs font-semibold leading-5 text-white" data-compare-count>{{ count($compareItems ?? []) }}</span>
                </a>

                <a href="{{ route('cart.index') }}" @class(['relative inline-flex items-center gap-1.5 px-2 py-2 text-sm font-medium', 'text-indigo-600' => route_is('cart.index'), 'text-gray-600 hover:text-indigo-600' => ! route_is('cart.index')]) data-cart-link>
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0z" /></svg>
                    {{ __('Cart') }}
                    <span x-show="$store.cart.count" x-text="$store.cart.count" @if (empty($cartCount)) style="display: none" @endif
                          class="rounded-full bg-red-600 px-1.5 text-xs font-semibold leading-5 text-white" data-cart-count>{{ $cartCount ?? 0 }}</span>
                </a>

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
                            <x-dropdown-link :href="route('orders.index')">{{ __('My orders') }}</x-dropdown-link>
                            <x-dropdown-link :href="route('addresses.index')">{{ __('Address book') }}</x-dropdown-link>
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

    {{-- Categories --}}
    @if ($navCategories->isNotEmpty())
        <div class="hidden border-t border-gray-100 sm:block">
            <div class="mx-auto flex max-w-7xl items-center gap-1 px-4 sm:px-6 lg:px-8">
                <a href="{{ route('products.index') }}" @class(['px-3 py-2.5 text-sm font-medium transition', 'text-indigo-600' => route_is('products.index'), 'text-gray-600 hover:text-indigo-600' => ! route_is('products.index')])>{{ __('All products') }}</a>
                @foreach ($navCategories as $navCategory)
                    @if ($navCategory->children->isEmpty())
                        <a href="{{ route('categories.show', $navCategory->slug) }}" class="px-3 py-2.5 text-sm font-medium text-gray-600 transition hover:text-indigo-600">{{ $navCategory->name }}</a>
                    @else
                        <div class="relative" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false">
                            <a href="{{ route('categories.show', $navCategory->slug) }}" class="inline-flex items-center gap-1 px-3 py-2.5 text-sm font-medium text-gray-600 transition hover:text-indigo-600"
                               @focus="open = true">
                                {{ $navCategory->name }}
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </a>
                            <div x-show="open" x-cloak x-transition.opacity class="absolute left-0 z-40 min-w-[12rem] rounded-lg border border-gray-100 bg-white py-1 shadow-lg">
                                @foreach ($navCategory->children as $child)
                                    <a href="{{ route('categories.show', $child->slug) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-700" @focus="open = true" @blur="open = false">{{ $child->name }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
                <a href="{{ route('warranty') }}" @class(['ml-auto inline-flex items-center gap-1.5 px-3 py-2.5 text-sm font-medium transition', 'text-indigo-600' => route_is('warranty'), 'text-gray-600 hover:text-indigo-600' => ! route_is('warranty')]) data-nav-warranty>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.6-4A12 12 0 0 1 12 3a12 12 0 0 1-8.6 3A12 12 0 0 0 12 21a12 12 0 0 0 8.6-15z" /></svg>
                    {{ __('Warranty lookup') }}
                </a>
            </div>
        </div>
    @endif

    {{-- Mobile menu --}}
    <div :class="{'block': open, 'hidden': ! open}" class="hidden border-t sm:hidden">
        <form action="{{ route('search') }}" method="GET" role="search" class="px-4 pt-3">
            <input type="search" name="q" value="{{ route_is('search') ? request('q') : '' }}" maxlength="100" placeholder="{{ __('Search phones, laptops, accessories...') }}"
                   aria-label="{{ __('Search') }}" class="w-full rounded-full border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
        </form>
        <div class="space-y-1 py-2">
            <x-responsive-nav-link :href="route('home')" :active="route_is('home')">{{ __('Home') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('products.index')" :active="route_is('products.index')">{{ __('All products') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('warranty')" :active="route_is('warranty')">{{ __('Warranty lookup') }}</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('cart.index')" :active="route_is('cart.index')">{{ __('Cart') }} (<span x-text="$store.cart.count">{{ $cartCount ?? 0 }}</span>)</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('compare.index')" :active="route_is('compare.index')">{{ __('Compare products') }} (<span x-text="$store.compare.items.length">{{ count($compareItems ?? []) }}</span>)</x-responsive-nav-link>
            @foreach ($navCategories as $navCategory)
                <x-responsive-nav-link :href="route('categories.show', $navCategory->slug)">{{ $navCategory->name }}</x-responsive-nav-link>
            @endforeach
            @auth
                <x-responsive-nav-link :href="route('dashboard')" :active="route_is('dashboard')">{{ __('My account') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('orders.index')" :active="route_is('orders.*')">{{ __('My orders') }}</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('addresses.index')" :active="route_is('addresses.*')">{{ __('Address book') }}</x-responsive-nav-link>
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
