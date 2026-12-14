@php
    use App\Enums\SerialStatus;
    use App\Http\Requests\Admin\SerialStoreRequest;

    $name = $product->getTranslation('name', 'vi');
    $badge = [
        'in_stock' => 'bg-green-50 text-green-700 ring-green-600/20',
        'reserved' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'sold' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'returned' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'defective' => 'bg-red-50 text-red-700 ring-red-600/20',
    ];
    $inventory = app(\App\Services\InventoryService::class);
@endphp
<x-admin.layout :title="'IMEIs · '.$name">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <a href="{{ route('admin.products.edit', $product) }}" class="text-sm text-indigo-600 hover:underline">← Back to {{ $name }}</a>
            <p class="mt-1 text-sm text-gray-500">Each unit is identified by its IMEI or serial number. A variant's stock is the number of its in-stock units.</p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Stock per variant --}}
        <x-admin.card title="Stock by variant" class="xl:col-span-2">
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($product->variants as $variant)
                    @php $c = $counts->get($variant->id, collect()); @endphp
                    <div class="rounded-md border border-gray-200 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900">{{ $variantOptions[$variant->id] ?: 'Default variant' }}</p>
                                <p class="truncate font-mono text-xs text-gray-400">{{ $variant->sku }}</p>
                            </div>
                            <span class="whitespace-nowrap text-lg font-semibold tabular-nums {{ $variant->stock ? 'text-gray-900' : 'text-red-600' }}">{{ $variant->stock }}</span>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">
                            {{ $c->get('in_stock', 0) }} in stock · {{ $c->get('reserved', 0) }} reserved · {{ $c->get('sold', 0) }} sold
                            @if ($c->get('defective', 0)) · <span class="text-red-600">{{ $c->get('defective') }} defective</span> @endif
                            @if ($c->get('returned', 0)) · {{ $c->get('returned') }} returned @endif
                        </p>
                    </div>
                @endforeach
            </div>
        </x-admin.card>

        {{-- Bulk add --}}
        <x-admin.card title="Add IMEIs">
            <form method="POST" action="{{ route('admin.products.serials.store', $product) }}" class="space-y-3">
                @csrf
                <div>
                    <label for="variant_id" class="mb-1 block text-sm font-medium text-gray-700">Variant</label>
                    <select id="variant_id" name="variant_id" class="w-full rounded-md border-gray-300 text-sm shadow-sm">
                        @foreach ($variantLabels as $id => $label)
                            <option value="{{ $id }}" @selected((string) old('variant_id', request('variant')) === (string) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('variant_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="serials" class="mb-1 block text-sm font-medium text-gray-700">IMEI / serial numbers</label>
                    <textarea id="serials" name="serials" rows="6" placeholder="One per line, e.g. from a barcode scanner"
                              class="w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('serials') border-red-500 @enderror">{{ old('serials') }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">Up to {{ SerialStoreRequest::MAX_LINES }} per batch. 15-digit numbers are checked as IMEIs.</p>
                    @foreach ($errors->get('serials') as $message) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @endforeach
                </div>
                <button class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Add to stock</button>
            </form>
        </x-admin.card>
    </div>

    {{-- Serial list --}}
    <div class="mt-6 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.products.serials.index', $product)" placeholder="Search IMEI / serial...">
                <x-admin.filter-select name="variant" placeholder="All variants" :options="$variantLabels" class="max-w-xs" />
                <x-admin.filter-select name="status" placeholder="All statuses" :options="SerialStatus::options()" />
            </x-admin.filter-bar>
            <p class="mt-3 text-sm text-gray-500">{{ $serials->total() }} {{ Str::plural('unit', $serials->total()) }}{{ $filtering ? ' match' : '' }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">IMEI / serial</th>
                        <th class="px-5 py-3">Variant</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Sold</th>
                        <th class="px-5 py-3">Warranty until</th>
                        <th class="px-5 py-3">Added</th>
                        <th class="px-5 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($serials as $serial)
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3 font-mono text-gray-900">
                                {{ $serial->serial_number }}
                                @if ($serial->note) <p class="font-sans text-xs text-gray-500">{{ $serial->note }}</p> @endif
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ $variantOptions[$serial->product_variant_id] ?: $variantLabels[$serial->product_variant_id] }}</td>
                            <td class="px-5 py-3">
                                <span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badge[$serial->status->value] }}">{{ $serial->status->label() }}</span>
                            </td>
                            <td class="px-5 py-3 text-gray-500">{{ $serial->sold_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $serial->warranty_expires_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $serial->created_at->format('d/m/Y') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                @if ($inventory->canEdit($serial))
                                    @foreach ($serial->status === SerialStatus::Returned ? ['in_stock', 'defective'] : [$serial->status === SerialStatus::InStock ? 'defective' : 'in_stock'] as $target)
                                        <form method="POST" action="{{ route('admin.serials.update', $serial) }}" class="inline">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $target }}">
                                            @if ($target === 'defective')
                                                <button class="rounded-md px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">Mark defective</button>
                                            @else
                                                <button class="rounded-md px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Back in stock</button>
                                            @endif
                                        </form>
                                    @endforeach
                                    @if ($inventory->canRemove($serial))
                                        <form method="POST" action="{{ route('admin.serials.destroy', $serial) }}" class="inline"
                                              onsubmit="return confirm(@js("Delete {$serial->serial_number}?"))">
                                            @csrf @method('DELETE')
                                            <button title="Delete" class="rounded-md p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" /></button>
                                        </form>
                                    @endif
                                @else
                                    <span class="text-xs text-gray-400">Managed by orders</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center text-sm text-gray-500">
                                {{ $filtering ? 'No units match your search.' : 'No IMEIs yet. Add them with the form above.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($serials->hasPages())
            <div class="border-t border-gray-200 px-5 py-3">{{ $serials->links() }}</div>
        @endif
    </div>
</x-admin.layout>
