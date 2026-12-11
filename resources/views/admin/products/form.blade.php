@php
    use App\Enums\ProductStatus;

    $editing = $product->exists;
    $locales = ['vi' => 'Vietnamese', 'en' => 'English'];
    $input = 'w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $cell = 'w-full rounded-md border-gray-300 px-2 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp
<x-admin.layout :title="$editing ? 'Edit product' : 'Add product'">
    <script>
        function productForm(state) {
            return {
                ...state,
                lang: 'vi',
                next: state.variants.length,
                get specsForCategory() {
                    return (this.categorySpecs[this.categoryId] || []).map(s => ({ ...this.specDefinitions[s.id], required: s.required }));
                },
                get productSpecs() { return this.specsForCategory.filter(s => !this.axes.includes(s.id)); },
                get axisCandidates() { return this.specsForCategory.filter(s => s.type === 'select'); },
                get axisSpecs() { return this.axes.map(id => this.specDefinitions[id]).filter(Boolean); },
                spec(id) {
                    if (!this.specValues[id]) this.specValues[id] = {};
                    const v = this.specValues[id];
                    v.value_id ??= '';
                    v.text ??= {};
                    v.text.vi ??= '';
                    v.text.en ??= '';
                    return v;
                },
                toggleAxis(id) {
                    this.axes = this.axes.includes(id) ? this.axes.filter(a => a !== id) : [...this.axes, id];
                },
                onCategoryChange() {
                    const allowed = this.axisCandidates.map(s => s.id);
                    this.axes = this.axes.filter(id => allowed.includes(id));
                },
                blankVariant(options = {}) {
                    const last = this.variants[this.variants.length - 1] || {};
                    return { key: 'n' + this.next++, id: null, sku: '', price: last.price ?? '', compare_at_price: last.compare_at_price ?? '',
                             cost_price: last.cost_price ?? '', stock: 0, is_active: true, options: { ...options }, locked: false };
                },
                addVariant() { this.variants.push(this.blankVariant()); },
                removeVariant(i) {
                    if (this.variants[i].locked) return;
                    this.variants.splice(i, 1);
                    if (this.defaultVariant >= this.variants.length || this.defaultVariant === i) this.defaultVariant = 0;
                    else if (this.defaultVariant > i) this.defaultVariant--;
                },
                // Adds a row for every option combination that no variant has yet.
                generate() {
                    if (!this.axisSpecs.length) return;
                    let combos = [{}];
                    for (const axis of this.axisSpecs) {
                        combos = combos.flatMap(c => axis.values.map(v => ({ ...c, [axis.id]: String(v.id) })));
                    }
                    const key = o => this.axes.map(id => String(o[id] ?? '')).join('-');
                    const existing = new Set(this.variants.map(v => key(v.options)));
                    // Fill the first empty row instead of leaving it behind.
                    if (this.variants.length === 1 && !this.variants[0].id && !key(this.variants[0].options).replace(/-/g, '')) this.variants = [];
                    for (const combo of combos) {
                        if (existing.has(key(combo))) continue;
                        const row = this.blankVariant(combo);
                        row.sku = this.suggestSku(combo);
                        this.variants.push(row);
                    }
                },
                suggestSku(combo) {
                    // ASCII, upper case, dashes: "Đen" -> "DEN" (Đ/đ has no combining accent to strip).
                    const ascii = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd');
                    const parts = [this.$refs.nameVi?.value || 'SKU', ...this.axes.map(id => this.specDefinitions[id].values.find(v => String(v.id) === String(combo[id]))?.label || '')];
                    return ascii(parts.join('-')).toUpperCase().replace(/[^A-Z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 64);
                },
                moveImage(i, step) {
                    const j = i + step;
                    if (j < 0 || j >= this.images.length) return;
                    [this.images[i], this.images[j]] = [this.images[j], this.images[i]];
                },
                // New uploads: previewed before saving; the real file input is rebuilt from this list.
                newImages: [],
                imageProblems: [],
                get keptImages() { return this.images.filter(img => !img.removed).length; },
                get mainImage() {
                    const kept = this.images.find(img => !img.removed);
                    return kept ? 'old-' + kept.id : (this.newImages[0] ? 'new-' + this.newImages[0].key : null);
                },
                addImages(event) {
                    this.imageProblems = [];
                    for (const file of event.target.files) {
                        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                            this.imageProblems.push(`${file.name} is not a JPG, PNG or WebP image.`);
                        } else if (file.size > 4 * 1024 * 1024) {
                            this.imageProblems.push(`${file.name} is larger than 4 MB.`);
                        } else if (this.keptImages + this.newImages.length >= {{ \App\Http\Requests\Admin\ProductRequest::MAX_IMAGES }}) {
                            this.imageProblems.push(`${file.name} was not added: a product can have at most {{ \App\Http\Requests\Admin\ProductRequest::MAX_IMAGES }} images.`);
                        } else {
                            this.newImages.push({ key: this.next++, file, url: URL.createObjectURL(file) });
                        }
                    }
                    event.target.value = '';
                    this.syncUploads();
                },
                removeNewImage(i) {
                    URL.revokeObjectURL(this.newImages[i].url);
                    this.newImages.splice(i, 1);
                    this.syncUploads();
                },
                syncUploads() {
                    const files = new DataTransfer();
                    this.newImages.forEach(img => files.items.add(img.file));
                    this.$refs.uploads.files = files.files;
                },
                error(key) { return (this.errors[key] || [])[0]; },
                hasErrors(prefix) { return Object.keys(this.errors).some(k => k === prefix || k.startsWith(prefix + '.')); },
            };
        }
    </script>

    @if ($errors->any())
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800">
            <p class="font-medium">Please fix {{ $errors->count() }} {{ Str::plural('problem', $errors->count()) }}:</p>
            <ul class="mt-2 list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $message) <li>{{ $message }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data" novalidate
          action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}"
          class="grid gap-6 xl:grid-cols-3"
          x-data="productForm(@js($state))">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="space-y-6 xl:col-span-2">
            {{-- Content in both languages --}}
            <x-admin.card>
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold">Content</h2>
                    <div class="flex rounded-md bg-gray-100 p-0.5 text-sm">
                        @foreach ($locales as $locale => $language)
                            <button type="button" @click="lang = '{{ $locale }}'"
                                    :class="lang === '{{ $locale }}' ? 'bg-white shadow-sm text-gray-900' : 'text-gray-500 hover:text-gray-700'"
                                    class="relative rounded px-3 py-1 font-medium">
                                {{ $language }}
                                @if (collect($errors->keys())->contains(fn ($key) => str_ends_with($key, ".$locale")))
                                    <span class="absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-red-500"></span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
                @foreach ($locales as $locale => $language)
                    <div class="space-y-4" x-show="lang === '{{ $locale }}'" @if ($locale !== 'vi') x-cloak @endif>
                        <x-admin.input :name="'name.'.$locale" :label="'Name'.($locale === 'vi' ? ' *' : '')"
                                       :value="$product->getTranslation('name', $locale, false)"
                                       :x-ref="$locale === 'vi' ? 'nameVi' : null" />
                        <x-admin.input :name="'slug.'.$locale" label="Slug" :value="$product->getTranslation('slug', $locale, false)"
                                       hint="Leave blank to generate it from the name{{ $locale === 'en' ? ' (the Vietnamese name if there is no English name)' : '' }}." />
                        <x-admin.textarea :name="'short_description.'.$locale" label="Short description" rows="2"
                                          :value="$product->getTranslation('short_description', $locale, false)" />
                        <x-admin.textarea :name="'description.'.$locale" label="Description" rows="8"
                                          :value="$product->getTranslation('description', $locale, false)" />
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-admin.input :name="'meta_title.'.$locale" label="Meta title" :value="$product->getTranslation('meta_title', $locale, false)" />
                            <x-admin.input :name="'meta_description.'.$locale" label="Meta description" :value="$product->getTranslation('meta_description', $locale, false)" />
                        </div>
                        @if ($locale === 'en')
                            <p class="text-xs text-gray-500">Blank English fields fall back to Vietnamese in the shop.</p>
                        @endif
                    </div>
                @endforeach
            </x-admin.card>

            {{-- Specs of the chosen category --}}
            <x-admin.card title="Specifications">
                <p x-show="!categoryId" class="text-sm text-gray-500">Choose a category to see its specs.</p>
                <p x-show="categoryId && !specsForCategory.length" x-cloak class="text-sm text-gray-500">This category has no specs. Assign them from the category form.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <template x-for="s in productSpecs" :key="s.id">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700">
                                <span x-text="s.name"></span><span x-show="s.unit" class="text-gray-400" x-text="` (${s.unit})`"></span><span x-show="s.required" class="text-red-500"> *</span>
                            </label>
                            <template x-if="s.type === 'select'">
                                <select :name="`specs[${s.id}][value_id]`" x-model="spec(s.id).value_id" class="{{ $input }}">
                                    <option value="">—</option>
                                    <template x-for="v in s.values" :key="v.id">
                                        <option :value="v.id" x-text="v.label" :selected="String(v.id) === String(spec(s.id).value_id)"></option>
                                    </template>
                                </select>
                            </template>
                            <template x-if="s.type === 'text'">
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="text" :name="`specs[${s.id}][text][vi]`" x-model="spec(s.id).text.vi" placeholder="Vietnamese" class="{{ $input }}">
                                    <input type="text" :name="`specs[${s.id}][text][en]`" x-model="spec(s.id).text.en" placeholder="English (optional)" class="{{ $input }}">
                                </div>
                            </template>
                            <template x-if="s.type === 'number'">
                                <input type="text" inputmode="decimal" :name="`specs[${s.id}][text][vi]`" x-model="spec(s.id).text.vi" class="{{ $input }}">
                            </template>
                            <template x-if="s.type === 'boolean'">
                                <select :name="`specs[${s.id}][text][vi]`" x-model="spec(s.id).text.vi" class="{{ $input }}">
                                    <option value="">—</option>
                                    <option value="1">Yes</option>
                                    <option value="0">No</option>
                                </select>
                            </template>
                            <p x-show="error(`specs.${s.id}`)" x-text="error(`specs.${s.id}`)" class="mt-1 text-sm text-red-600"></p>
                        </div>
                    </template>
                </div>
            </x-admin.card>

        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            <x-admin.card title="Organization">
                <div class="space-y-4">
                    <div>
                        <label for="status" class="mb-1 block text-sm font-medium text-gray-700">Status *</label>
                        <select id="status" name="status" class="{{ $input }}">
                            @foreach (ProductStatus::options() as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $product->status?->value) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Only active products appear in the shop.</p>
                        @error('status') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="category_id" class="mb-1 block text-sm font-medium text-gray-700">Category *</label>
                        <select id="category_id" name="category_id" x-model.number="categoryId" @change="onCategoryChange()" class="{{ $input }}">
                            <option value="">— Choose —</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>
                                    {{ str_repeat('— ', $category->depth) }}{{ $category->getTranslation('name', 'vi') }}
                                </option>
                            @endforeach
                        </select>
                        @error('category_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="brand_id" class="mb-1 block text-sm font-medium text-gray-700">Brand</label>
                        <select id="brand_id" name="brand_id" class="{{ $input }}">
                            <option value="">— None —</option>
                            @foreach ($brands as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('brand_id', $product->brand_id) === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('brand_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-admin.input name="warranty_months" label="Warranty (months) *" type="number" min="0" max="120" :value="$product->warranty_months" />
                    <div class="space-y-2">
                        <input type="hidden" name="is_featured" value="0">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="is_featured" value="1" class="rounded border-gray-300 text-indigo-600" @checked(old('is_featured', $product->is_featured))>
                            Featured on the home page
                        </label>
                        <input type="hidden" name="track_serial" value="0">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="track_serial" value="1" x-model="trackSerial" class="rounded border-gray-300 text-indigo-600">
                            Track IMEI / serial per unit
                        </label>
                        @error('track_serial') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-admin.card>

            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Save changes' : 'Create product' }}</button>
                <a href="{{ route('admin.products.index') }}" class="rounded-md border px-4 py-2 text-sm hover:bg-gray-50">Cancel</a>
            </div>
        </div>

        <div class="space-y-6 xl:col-span-3">
            {{-- Variants --}}
            <x-admin.card title="Variants">
                <div class="mb-4">
                    <p class="text-sm text-gray-700">Variants differ by</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <template x-for="s in axisCandidates" :key="s.id">
                            <button type="button" @click="toggleAxis(s.id)"
                                    :class="axes.includes(s.id) ? 'border-indigo-500 bg-indigo-50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:border-gray-400'"
                                    class="rounded-full border px-3 py-1 text-sm" x-text="s.name"></button>
                        </template>
                        <span x-show="!axisCandidates.length" class="text-sm text-gray-400">No select specs in this category: the product has a single variant.</span>
                        <button type="button" x-show="axes.length" @click="generate()"
                                class="ml-auto rounded-md border border-gray-300 px-3 py-1 text-sm text-gray-700 hover:bg-gray-50">Add all combinations</button>
                    </div>
                    <template x-for="id in axes" :key="id"><input type="hidden" name="axes[]" :value="id"></template>
                    <p x-show="error('axes')" x-text="error('axes')" class="mt-1 text-sm text-red-600"></p>
                    <p x-show="error('variants')" x-text="error('variants')" class="mt-2 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"></p>
                </div>

                <div class="-mx-5 overflow-x-auto px-5">
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-xs text-gray-500">
                            <tr>
                                <template x-for="s in axisSpecs" :key="s.id"><th class="py-2 pr-2" x-text="s.name"></th></template>
                                <th class="py-2 pr-2">SKU *</th>
                                <th class="py-2 pr-2">Price (₫) *</th>
                                <th class="py-2 pr-2">Compare-at</th>
                                <th class="py-2 pr-2">Cost</th>
                                <th class="w-20 py-2 pr-2">Stock</th>
                                <th class="py-2 pr-2 text-center">Active</th>
                                <th class="py-2 pr-2 text-center">Default</th>
                                <th class="w-10 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(v, i) in variants" :key="v.key">
                                <tr class="align-top">
                                    <template x-for="s in axisSpecs" :key="s.id">
                                        <td class="py-1.5 pr-2">
                                            <select :name="`variants[${i}][options][${s.id}]`" x-model="v.options[s.id]" class="{{ $cell }} min-w-[6.5rem]">
                                                <option value="">—</option>
                                                <template x-for="o in s.values" :key="o.id">
                                                    <option :value="o.id" x-text="o.label" :selected="String(o.id) === String(v.options[s.id])"></option>
                                                </template>
                                            </select>
                                        </td>
                                    </template>
                                    <td class="py-1.5 pr-2">
                                        <input type="hidden" :name="`variants[${i}][id]`" :value="v.id ?? ''">
                                        <input type="text" :name="`variants[${i}][sku]`" x-model="v.sku" class="{{ $cell }} min-w-[14rem] font-mono uppercase">
                                    </td>
                                    <td class="py-1.5 pr-2"><input type="text" inputmode="numeric" :name="`variants[${i}][price]`" x-model="v.price" class="{{ $cell }} min-w-[7rem] text-right"></td>
                                    <td class="py-1.5 pr-2"><input type="text" inputmode="numeric" :name="`variants[${i}][compare_at_price]`" x-model="v.compare_at_price" class="{{ $cell }} min-w-[7rem] text-right"></td>
                                    <td class="py-1.5 pr-2"><input type="text" inputmode="numeric" :name="`variants[${i}][cost_price]`" x-model="v.cost_price" class="{{ $cell }} min-w-[7rem] text-right"></td>
                                    <td class="py-1.5 pr-2">
                                        <input type="text" inputmode="numeric" :name="`variants[${i}][stock]`" x-model="v.stock" :disabled="trackSerial"
                                               :title="trackSerial ? 'Stock comes from in-stock IMEIs' : ''"
                                               class="{{ $cell }} text-right disabled:bg-gray-100 disabled:text-gray-500">
                                    </td>
                                    <td class="py-1.5 pr-2 text-center">
                                        <input type="hidden" :name="`variants[${i}][is_active]`" value="0">
                                        <input type="checkbox" :name="`variants[${i}][is_active]`" value="1" x-model="v.is_active" class="mt-2 rounded border-gray-300 text-indigo-600">
                                    </td>
                                    <td class="py-1.5 pr-2 text-center">
                                        <input type="radio" name="default_variant" :value="i" :checked="defaultVariant === i" @change="defaultVariant = i" class="mt-2 border-gray-300 text-indigo-600">
                                    </td>
                                    <td class="py-1.5 text-right">
                                        <button type="button" x-show="!v.locked && variants.length > 1" @click="removeVariant(i)" title="Remove variant"
                                                class="rounded-md p-2 text-gray-400 hover:bg-red-50 hover:text-red-600"><x-admin.icon name="trash" /></button>
                                        <span x-show="v.locked" title="Has IMEIs or orders: deactivate instead" class="inline-block cursor-not-allowed p-2 text-gray-200"><x-admin.icon name="trash" /></span>
                                    </td>
                                </tr>
                            </template>
                            <template x-for="(v, i) in variants" :key="'e' + v.key">
                                <tr x-show="hasErrors(`variants.${i}`)">
                                    <td :colspan="axisSpecs.length + 8" class="pb-2 text-xs text-red-600">
                                        <span x-text="`Variant #${i + 1}: ` + Object.keys(errors).filter(k => k.startsWith(`variants.${i}.`)).map(k => errors[k][0]).join(' ')"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 flex items-center justify-between">
                    <button type="button" @click="addVariant()" x-show="axes.length || variants.length === 0"
                            class="inline-flex items-center gap-1.5 rounded-md border border-dashed border-gray-300 px-3 py-1.5 text-sm text-gray-600 hover:border-indigo-400 hover:text-indigo-600">
                        <x-admin.icon name="plus" /> Add variant
                    </button>
                    <p class="text-xs text-gray-500" x-show="trackSerial">
                        Stock of IMEI-tracked products comes from their in-stock IMEIs.
                        @if ($editing && $product->track_serial)
                            @can('inventory.manage')
                                <a href="{{ route('admin.products.serials.index', $product) }}" class="ml-1 font-medium text-indigo-600 hover:underline">Manage IMEIs →</a>
                            @endcan
                        @endif
                    </p>
                </div>
            </x-admin.card>

            {{-- Images --}}
            <x-admin.card title="Images">
                <p class="mb-3 text-sm text-gray-500">The first image is the main image. JPG, PNG or WebP, up to 4 MB each, {{ \App\Http\Requests\Admin\ProductRequest::MAX_IMAGES }} images at most.</p>
                <div class="mb-4 grid grid-cols-3 gap-3 sm:grid-cols-5 lg:grid-cols-6" x-show="images.length || newImages.length">
                    <template x-for="(img, i) in images" :key="img.id">
                        <div class="relative rounded-md border p-1" :class="img.removed ? 'border-red-300 opacity-40' : 'border-gray-200'">
                            <img :src="img.url" alt="" class="aspect-square w-full rounded bg-gray-50 object-contain">
                            <span x-show="mainImage === 'old-' + img.id" class="absolute left-1 top-1 rounded bg-indigo-600 px-1.5 py-0.5 text-[10px] font-medium text-white">Main</span>
                            <input type="hidden" name="image_order[]" :value="img.id" :disabled="img.removed">
                            <input type="hidden" name="remove_images[]" :value="img.id" :disabled="!img.removed">
                            <div class="mt-1 flex justify-between text-xs">
                                <span class="flex">
                                    <button type="button" class="rounded px-1 text-gray-500 hover:bg-gray-100" @click="moveImage(i, -1)" title="Move left">←</button>
                                    <button type="button" class="rounded px-1 text-gray-500 hover:bg-gray-100" @click="moveImage(i, 1)" title="Move right">→</button>
                                </span>
                                <button type="button" class="rounded px-1" :class="img.removed ? 'text-indigo-600' : 'text-red-600'"
                                        @click="img.removed = !img.removed" x-text="img.removed ? 'Undo' : 'Remove'"></button>
                            </div>
                        </div>
                    </template>
                    <template x-for="(img, i) in newImages" :key="img.key">
                        <div class="relative rounded-md border border-dashed border-indigo-300 p-1">
                            <img :src="img.url" alt="" class="aspect-square w-full rounded bg-gray-50 object-contain">
                            <span class="absolute left-1 top-1 rounded px-1.5 py-0.5 text-[10px] font-medium text-white"
                                  :class="mainImage === 'new-' + img.key ? 'bg-indigo-600' : 'bg-gray-500'"
                                  x-text="mainImage === 'new-' + img.key ? 'Main · new' : 'New'"></span>
                            <div class="mt-1 flex justify-between text-xs">
                                <span class="truncate text-gray-500" x-text="img.file.name"></span>
                                <button type="button" class="rounded px-1 text-red-600" @click="removeNewImage(i)">Remove</button>
                            </div>
                        </div>
                    </template>
                </div>
                <input type="file" name="images[]" multiple x-ref="uploads" class="hidden">
                <label class="flex cursor-pointer flex-col items-center justify-center rounded-md border-2 border-dashed border-gray-300 px-4 py-6 text-sm text-gray-600 hover:border-indigo-400 hover:text-indigo-600">
                    <x-admin.icon name="plus" class="mb-1 h-5 w-5" />
                    <span>Choose images</span>
                    <span class="text-xs text-gray-400">You can pick several at once; new images go after the existing ones.</span>
                    <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" @change="addImages($event)">
                </label>
                <template x-for="problem in imageProblems"><p class="mt-1 text-sm text-red-600" x-text="problem"></p></template>
                @if ($errors->any())
                    <p class="mt-1 text-xs text-amber-700">Images chosen before the failed save were not uploaded: please choose them again.</p>
                @endif
            </x-admin.card>
            <div class="flex justify-end gap-3">
                <a href="{{ route('admin.products.index') }}" class="rounded-md border px-4 py-2 text-sm hover:bg-gray-50">Cancel</a>
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ $editing ? 'Save changes' : 'Create product' }}</button>
            </div>
        </div>
    </form>
</x-admin.layout>
