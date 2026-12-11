@props(['title' => null])
<section {{ $attributes->class('rounded-lg bg-white p-5 shadow-sm') }}>
    @if ($title)
        <h2 class="mb-4 text-base font-semibold">{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>
