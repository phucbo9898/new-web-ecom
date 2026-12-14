{{--
    Floating comparison tray (bottom of every shop page except the compare page) and the compare toast.
    Seeds $store.compare with the server's list. $items comes from CompareService::summary().
--}}
@props(['items' => []])
@php
    $flash = session('compare_message');
    $onComparePage = route_is('compare.index');
@endphp
<script>
    window.compareState = @js([
        'items' => $items,
        'max' => \App\Services\CompareService::MAX,
        'flash' => $flash,
        'messages' => ['error' => __('Something went wrong. Please try again.')],
        'urls' => ['suggestions' => route('compare.suggestions')],
        'reloadOnChange' => $onComparePage,
    ]);
</script>

<div x-data="{ open: true }" data-compare-bar>
    {{-- Toast --}}
    <div x-show="$store.compare.message" x-cloak x-transition.opacity
         class="fixed inset-x-4 top-4 z-50 mx-auto max-w-md sm:left-auto sm:right-6 sm:mx-0" role="status" aria-live="polite">
        <div class="flex items-start gap-3 rounded-xl border bg-white p-4 shadow-lg"
             :class="$store.compare.message?.ok ? 'border-green-200' : 'border-amber-200'">
            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full"
                  :class="$store.compare.message?.ok ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'">
                <svg x-show="$store.compare.message?.ok" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                <svg x-show="! $store.compare.message?.ok" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 8v5m0 3.5v.01" /></svg>
            </span>
            <div class="min-w-0 flex-1 text-sm">
                <p class="text-gray-800" x-text="$store.compare.message?.text"></p>
                <button type="button" x-show="$store.compare.replaceUrl" @click="$store.compare.replace()"
                        class="mt-2 font-semibold text-indigo-600 hover:text-indigo-700">{{ __('Start a new comparison with this product') }}</button>
            </div>
            <button type="button" @click="$store.compare.dismiss()" class="text-gray-400 hover:text-gray-600" aria-label="{{ __('Close') }}">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
        </div>
    </div>

    <x-shop.compare-picker />

    @unless ($onComparePage)
        {{-- Keeps the footer clear of the tray. --}}
        <div x-show="$store.compare.items.length && open" x-cloak class="h-28 sm:h-24" aria-hidden="true"></div>

        {{-- Collapsed --}}
        <button type="button" x-show="$store.compare.items.length && ! open" x-cloak @click="open = true"
                class="fixed bottom-4 right-4 z-40 inline-flex items-center gap-2 rounded-full bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg hover:bg-indigo-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h6v14H4zM14 5h6v14h-6zM12 3v18" /></svg>
            {{ __('Compare') }} (<span x-text="$store.compare.items.length"></span>)
        </button>

        {{-- Tray --}}
        <section x-show="$store.compare.items.length && open" x-cloak x-transition
                 class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 shadow-[0_-4px_20px_rgba(0,0,0,0.08)] backdrop-blur"
                 aria-label="{{ __('Compare products') }}">
            <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:px-6 lg:px-8">
                <div class="grid flex-1 grid-cols-3 gap-2 sm:gap-3">
                    <template x-for="i in $store.compare.max" :key="i">
                        <div class="relative flex h-16 items-center gap-2 rounded-lg border p-1.5 sm:p-2"
                             :class="$store.compare.items[i - 1] ? 'border-gray-200 bg-white' : 'border-dashed border-gray-300 bg-gray-50'">
                            <template x-if="$store.compare.items[i - 1]">
                                <div class="flex min-w-0 flex-1 items-center gap-2">
                                    <a :href="$store.compare.items[i - 1].url" class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-md bg-gray-50">
                                        <img x-show="$store.compare.items[i - 1].image" :src="$store.compare.items[i - 1].image" alt="" class="h-full w-full object-contain">
                                        <svg x-show="! $store.compare.items[i - 1].image" class="h-7 w-7 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>
                                    </a>
                                    <a :href="$store.compare.items[i - 1].url" class="hidden min-w-0 flex-1 text-xs font-medium leading-snug text-gray-800 hover:text-indigo-600 sm:line-clamp-2 sm:text-sm"
                                       x-text="$store.compare.items[i - 1].name"></a>
                                    <button type="button" @click="$store.compare.remove($store.compare.items[i - 1])"
                                            class="absolute -right-2 -top-2 flex h-6 w-6 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm hover:text-red-600"
                                            :aria-label="@js(__('Remove')) + ' ' + $store.compare.items[i - 1].name">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <template x-if="! $store.compare.items[i - 1]">
                                <button type="button" @click="$store.compare.openPicker()" data-compare-open-picker
                                        class="flex h-full w-full items-center justify-center gap-1 rounded-md text-xs text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-600 sm:text-sm">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                                    <span class="hidden sm:inline">{{ __('Add a product') }}</span>
                                    <span class="sr-only sm:hidden">{{ __('Add a product') }}</span>
                                </button>
                            </template>
                        </div>
                    </template>
                </div>

                <div class="flex shrink-0 flex-col items-stretch gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                    <a href="{{ route('compare.index') }}"
                       class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 sm:px-5 sm:py-2.5"
                       :class="$store.compare.items.length < 2 && 'opacity-60'"
                       :title="$store.compare.items.length < 2 ? @js(__('Add at least one more product to compare')) : ''">
                        {{ __('Compare now') }}
                    </a>
                    <div class="flex items-center justify-center gap-3 text-xs sm:flex-col sm:items-start sm:gap-1 sm:text-sm">
                        <button type="button" @click="$store.compare.clear(@js(route('compare.clear')))" class="text-gray-500 hover:text-red-600">{{ __('Clear all') }}</button>
                        <button type="button" @click="open = false" class="text-gray-500 hover:text-gray-800">{{ __('Minimize') }}</button>
                    </div>
                </div>
            </div>
        </section>
    @endunless
</div>
