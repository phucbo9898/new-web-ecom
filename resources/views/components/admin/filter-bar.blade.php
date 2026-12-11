{{--
    Search + filter toolbar for admin list screens (GET form, keyword in `q`).
    Put extra filters (e.g. <x-admin.filter-select>) in the slot. "Clear filters" appears while any filter is set.
--}}
@props(['placeholder' => 'Search...', 'action' => null])
@php
    $action ??= url()->current();
    $active = collect(request()->except('page'))->filter(fn ($value) => filled($value))->isNotEmpty();
@endphp
<form method="GET" action="{{ $action }}" role="search" {{ $attributes->class('flex flex-wrap items-center gap-3') }}>
    <div class="relative min-w-[16rem] flex-1 sm:max-w-sm">
        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd"/>
        </svg>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" aria-label="Search keyword" maxlength="100"
               class="w-full rounded-md border-gray-300 py-2 pl-9 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
    </div>
    {{ $slot }}
    <button class="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">Search</button>
    @if ($active)
        <a href="{{ $action }}" class="text-sm text-gray-500 hover:text-gray-900">Clear filters</a>
    @endif
</form>
