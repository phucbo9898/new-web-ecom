@php
    use App\Enums\AttributeType;

    $editing = $attribute->exists;
    $rows = collect(old('values', $attribute->values->map(fn ($value) => [
        'id' => $value->id,
        'value' => ['vi' => $value->getTranslation('value', 'vi', false), 'en' => $value->getTranslation('value', 'en', false)],
        'color_hex' => $value->color_hex,
    ])->all()))->values()->map(fn ($row, $i) => [
        'key' => $i,
        'id' => $row['id'] ?? null,
        'vi' => $row['value']['vi'] ?? '',
        'en' => $row['value']['en'] ?? '',
        'color' => $row['color_hex'] ?? '',
        'used' => in_array((int) ($row['id'] ?? 0), $usedValueIds, true),
    ]);
    $type = old('type', $attribute->type?->value);
@endphp
<x-admin.layout :title="$editing ? 'Edit spec' : 'Add spec'">
    <form method="POST" action="{{ $editing ? route('admin.attributes.update', $attribute) : route('admin.attributes.store') }}"
          class="grid gap-6 lg:grid-cols-3"
          x-data="{
              type: @js($type),
              rows: @js($rows),
              next: {{ $rows->count() }},
              add() { this.rows.push({ key: 'n' + this.next++, id: null, vi: '', en: '', color: '', used: false }); this.$nextTick(() => this.$refs.options.querySelector('tr:last-child input')?.focus()); },
              move(i, step) { const j = i + step; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; },
          }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="General">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="name.vi" label="Name (Vietnamese) *" :value="$attribute->getTranslation('name', 'vi', false)" required />
                    <x-admin.input name="name.en" label="Name (English)" :value="$attribute->getTranslation('name', 'en', false)"
                                   hint="Falls back to the Vietnamese name when blank." />
                    <x-admin.input name="code" label="Code *" :value="$attribute->code" required maxlength="50"
                                   hint="Lowercase letters, digits and underscores, e.g. screen_size." />
                    <x-admin.input name="unit" label="Unit" :value="$attribute->unit" maxlength="20" hint="Shown after the value, e.g. inch, mAh." />
                </div>
            </x-admin.card>

            <x-admin.card title="Options" x-show="type === '{{ AttributeType::Select->value }}'">
                <p class="mb-3 text-sm text-gray-500">The choices for this spec, in display order. A color makes it show as a swatch in the shop.</p>
                @error('values') <p class="mb-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p> @enderror
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs text-gray-500">
                        <tr>
                            <th class="w-16 py-2"></th>
                            <th class="py-2 pr-2">Vietnamese *</th>
                            <th class="py-2 pr-2">English</th>
                            <th class="w-40 py-2 pr-2">Color</th>
                            <th class="w-10 py-2"></th>
                        </tr>
                    </thead>
                    <tbody x-ref="options">
                        <template x-for="(row, i) in rows" :key="row.key">
                            <tr class="align-top">
                                <td class="py-1.5">
                                    <input type="hidden" :name="`values[${i}][id]`" :value="row.id ?? ''" :disabled="type !== '{{ AttributeType::Select->value }}'">
                                    <div class="flex text-gray-400">
                                        <button type="button" class="rounded p-1 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30" title="Move up" @click="move(i, -1)" :disabled="i === 0">↑</button>
                                        <button type="button" class="rounded p-1 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-30" title="Move down" @click="move(i, 1)" :disabled="i === rows.length - 1">↓</button>
                                    </div>
                                </td>
                                <td class="py-1.5 pr-2">
                                    <input type="text" :name="`values[${i}][value][vi]`" x-model="row.vi" maxlength="100" required :disabled="type !== '{{ AttributeType::Select->value }}'"
                                           class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </td>
                                <td class="py-1.5 pr-2">
                                    <input type="text" :name="`values[${i}][value][en]`" x-model="row.en" maxlength="100" :disabled="type !== '{{ AttributeType::Select->value }}'"
                                           class="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </td>
                                <td class="py-1.5 pr-2">
                                    <div class="flex items-center gap-2">
                                        <input type="color" class="h-9 w-9 shrink-0 cursor-pointer rounded border border-gray-300 p-0.5"
                                               :value="row.color || '#ffffff'" @input="row.color = $event.target.value" title="Pick a color">
                                        <input type="text" :name="`values[${i}][color_hex]`" x-model="row.color" placeholder="none" maxlength="7" :disabled="type !== '{{ AttributeType::Select->value }}'"
                                               class="w-full rounded-md border-gray-300 font-mono text-xs shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    </div>
                                </td>
                                <td class="py-1.5 text-right">
                                    <button type="button" x-show="!row.used" @click="rows.splice(i, 1)" title="Remove option"
                                            class="rounded-md p-2 text-gray-400 hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" /></button>
                                    <span x-show="row.used" title="Used by products, cannot be removed" class="inline-block cursor-not-allowed p-2 text-gray-200"><x-admin.icon name="trash" /></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                @foreach ($errors->get('values.*') as $field => $messages)
                    <p class="mt-1 text-sm text-red-600">Option #{{ ((int) explode('.', $field)[1]) + 1 }}: {{ $messages[0] }}</p>
                @endforeach
                <p x-show="rows.length === 0" class="py-4 text-center text-sm text-gray-500">No options yet.</p>
                <button type="button" @click="add()" class="mt-3 inline-flex items-center gap-1.5 rounded-md border border-dashed border-gray-300 px-3 py-1.5 text-sm text-gray-600 hover:border-indigo-400 hover:text-indigo-600">
                    <x-admin.icon name="plus" /> Add option
                </button>
            </x-admin.card>

            <x-admin.card title="Options" x-show="type !== '{{ AttributeType::Select->value }}'" x-cloak>
                <p class="text-sm text-gray-500">This type has no predefined options: each product enters its own value.</p>
                @if ($editing && $attribute->type === AttributeType::Select && $attribute->values->isNotEmpty())
                    <p x-show="type !== @js(AttributeType::Select->value)" class="mt-2 text-sm text-amber-700">Saving will delete the {{ $attribute->values->count() }} existing options.</p>
                @endif
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Settings">
                <div class="space-y-4">
                    <div>
                        <label for="type" class="mb-1 block text-sm font-medium text-gray-700">Type *</label>
                        <select id="type" name="type" x-model="type" @disabled($inUse)
                                class="w-full rounded-md border-gray-300 text-sm shadow-sm disabled:bg-gray-100 disabled:text-gray-500">
                            @foreach (AttributeType::options() as $value => $label)
                                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if ($inUse)
                            <input type="hidden" name="type" value="{{ $attribute->type->value }}">
                            <p class="mt-1 text-xs text-gray-500">Locked: products use this spec.</p>
                        @endif
                        @error('type') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-admin.input name="sort_order" label="Sort order" type="number" min="0" :value="$attribute->sort_order ?? 0" />
                    <div>
                        <input type="hidden" name="is_filterable" value="0">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="is_filterable" value="1" class="rounded border-gray-300 text-indigo-600"
                                   @checked(old('is_filterable', $attribute->is_filterable))> Use as a shop filter
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Not available for text specs.</p>
                        @error('is_filterable') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-admin.card>

            @if ($editing)
                <x-admin.card title="Used in categories">
                    @forelse ($attribute->categories as $category)
                        <a href="{{ route('admin.categories.edit', $category) }}" class="mb-1 mr-1 inline-block rounded-full bg-gray-100 px-2.5 py-0.5 text-xs text-gray-700 hover:bg-indigo-50 hover:text-indigo-700">
                            {{ $category->getTranslation('name', 'vi') }}
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">Not assigned to any category yet.</p>
                    @endforelse
                    <p class="mt-2 text-xs text-gray-400">Assign specs to categories from the category form.</p>
                </x-admin.card>
            @endif

            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Save changes' : 'Create spec' }}</button>
                <a href="{{ route('admin.attributes.index') }}" class="rounded-md border px-4 py-2 text-sm hover:bg-gray-50">Cancel</a>
            </div>
        </div>
    </form>
</x-admin.layout>
