{{--
    "Add a product" dialog of the comparison: searches products of the listed category (CompareService::suggestions)
    and adds them without leaving the page. Opened with $store.compare.openPicker().
--}}
<div x-show="$store.compare.picker.open" x-cloak
     x-effect="document.body.classList.toggle('overflow-hidden', $store.compare.picker.open); $store.compare.picker.open && $nextTick(() => $refs.pickerInput.focus())"
     @keydown.escape.window="$store.compare.closePicker()"
     class="fixed inset-0 z-50 flex items-end justify-center sm:items-start sm:p-6 sm:pt-[10vh]"
     role="dialog" aria-modal="true" aria-labelledby="compare-picker-title" data-compare-picker>
    <div x-show="$store.compare.picker.open" x-transition.opacity class="absolute inset-0 bg-gray-900/50" @click="$store.compare.closePicker()"></div>

    <div x-show="$store.compare.picker.open" x-transition
         class="relative flex max-h-[85vh] w-full flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl sm:max-w-xl sm:rounded-2xl">
        <div class="flex items-start justify-between gap-3 border-b border-gray-100 px-5 pb-3 pt-4">
            <div>
                <h2 id="compare-picker-title" class="text-base font-semibold text-gray-900">{{ __('Add a product to compare') }}</h2>
                <p class="mt-0.5 text-sm text-gray-500" x-show="$store.compare.picker.category">
                    {{ __('Category') }}: <span class="font-medium text-gray-700" x-text="$store.compare.picker.category"></span>
                    · <span x-text="$store.compare.items.length"></span>/<span x-text="$store.compare.max"></span>
                </p>
            </div>
            <button type="button" @click="$store.compare.closePicker()" class="rounded-full p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600" aria-label="{{ __('Close') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div class="px-5 py-3">
            <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5" /></svg>
                <input type="search" x-ref="pickerInput" maxlength="100" autocomplete="off"
                       x-model="$store.compare.picker.query" @input.debounce.300ms="$store.compare.search()"
                       placeholder="{{ __('Search by name, brand...') }}" aria-label="{{ __('Search products to compare') }}"
                       class="w-full rounded-lg border-gray-300 py-2.5 pl-9 pr-3 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
        </div>

        <div class="min-h-[12rem] flex-1 overflow-y-auto px-2 pb-3" aria-live="polite">
            <p x-show="$store.compare.picker.loading && ! $store.compare.picker.items.length" class="px-3 py-8 text-center text-sm text-gray-500">{{ __('Searching...') }}</p>
            <p x-show="$store.compare.picker.failed" class="px-3 py-8 text-center text-sm text-red-600">{{ __('Something went wrong. Please try again.') }}</p>
            <p x-show="! $store.compare.picker.loading && ! $store.compare.picker.failed && ! $store.compare.picker.items.length"
               class="px-3 py-8 text-center text-sm text-gray-500">{{ __('No matching products in this category.') }}</p>

            <ul class="divide-y divide-gray-100" :class="$store.compare.picker.loading && 'opacity-60'">
                <template x-for="item in $store.compare.picker.items" :key="item.id">
                    <li class="flex items-center gap-3 rounded-lg px-3 py-2.5 hover:bg-gray-50" data-picker-item>
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-50">
                            <img x-show="item.image" :src="item.image" alt="" class="h-full w-full object-contain" loading="lazy">
                            <svg x-show="! item.image" class="h-7 w-7 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium uppercase tracking-wide text-gray-400" x-text="item.brand"></p>
                            <a :href="item.url" class="line-clamp-2 text-sm font-medium text-gray-900 hover:text-indigo-600" x-text="item.name"></a>
                            <p class="mt-0.5 text-sm">
                                <span x-show="item.from" class="text-xs text-gray-500">{{ __('From') }}</span>
                                <span class="font-semibold text-red-600" x-text="item.price"></span>
                                <span x-show="! item.in_stock" class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-500">{{ __('Out of stock') }}</span>
                            </p>
                        </div>
                        <button type="button" @click="$store.compare.pick(item)" :disabled="$store.compare.busy"
                                class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-indigo-600 px-3 py-1.5 text-sm font-semibold text-indigo-600 transition hover:bg-indigo-600 hover:text-white disabled:opacity-50">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                            {{ __('Add') }}
                        </button>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</div>
