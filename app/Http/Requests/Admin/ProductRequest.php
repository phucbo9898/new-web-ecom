<?php

namespace App\Http\Requests\Admin;

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Enums\SerialStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create/update a product with its specs, variants and images in one form.
 * Route authorization (can:catalog.manage) is done by middleware.
 *
 * Payload:
 *   specs[attribute_id][value_id]            select spec
 *   specs[attribute_id][text][vi|en]         text spec (number/boolean use text.vi only)
 *   axes[]                                   select specs the variants differ by (max 3)
 *   variants[i][id|sku|price|compare_at_price|cost_price|stock|is_active|options[attribute_id]]
 *   default_variant                          index of the default row
 *   images[] (uploads), remove_images[], image_order[] (media ids)
 */
class ProductRequest extends FormRequest
{
    /** Translated text fields => max length. */
    public const TRANSLATED = [
        'name' => 255,
        'short_description' => 1000,
        'description' => 20000,
        'meta_title' => 255,
        'meta_description' => 500,
    ];

    public const MAX_VARIANTS = 100;

    public const MAX_AXES = 3;

    public const MAX_IMAGES = 20;

    public const MAX_PRICE = 10_000_000_000; // VND

    private ?Category $categoryWithSpecs = null;

    protected function prepareForValidation(): void
    {
        $name = (array) $this->input('name', []);
        $slug = (array) $this->input('slug', []);
        $nameVi = (string) ($name['vi'] ?? '');

        $variants = collect((array) $this->input('variants', []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => array_merge($row, [
                'sku' => Str::upper(trim((string) ($row['sku'] ?? ''))),
                'price' => self::money($row['price'] ?? null),
                'compare_at_price' => self::money($row['compare_at_price'] ?? null),
                'cost_price' => self::money($row['cost_price'] ?? null),
                'stock' => self::money($row['stock'] ?? null),
                'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options' => array_filter((array) ($row['options'] ?? []), 'filled'),
            ]))
            ->values()->all();

        $this->merge([
            'slug' => [
                'vi' => Str::slug(filled($slug['vi'] ?? null) ? $slug['vi'] : $nameVi),
                'en' => Str::slug(filled($slug['en'] ?? null) ? $slug['en'] : (filled($name['en'] ?? null) ? $name['en'] : $nameVi)),
            ],
            'is_featured' => $this->boolean('is_featured'),
            'track_serial' => $this->boolean('track_serial'),
            'axes' => collect((array) $this->input('axes', []))->filter('filled')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            'variants' => $variants,
        ]);
    }

    /** "25.990.000" or "25,990,000 ₫" -> 25990000; blank -> null; anything else is left for validation. */
    private static function money(mixed $value): mixed
    {
        if (! is_string($value) && ! is_int($value)) {
            return $value === null ? null : $value;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $digits = preg_replace('/[\s.,₫đ]/u', '', $value);

        return ctype_digit($digits) ? (int) $digits : $value;
    }

    public function rules(): array
    {
        $product = $this->route('product');

        $rules = [];
        foreach (self::TRANSLATED as $field => $max) {
            $rules[$field] = ['nullable', 'array'];
            $rules["$field.vi"] = [$field === 'name' ? 'required' : 'nullable', 'string', "max:$max"];
            $rules["$field.en"] = ['nullable', 'string', "max:$max"];
        }
        foreach (['vi', 'en'] as $locale) {
            // Trashed products keep their slugs so they can be restored.
            $rules["slug.$locale"] = ['required', 'string', 'max:255', Rule::unique('products', "slug->$locale")->ignore($product)];
        }

        return $rules + [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'is_featured' => ['boolean'],
            'track_serial' => ['boolean'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:120'],
            'specs' => ['nullable', 'array'],
            'axes' => ['array', 'max:'.self::MAX_AXES],
            'axes.*' => ['integer'],
            'variants' => ['required', 'array', 'min:1', 'max:'.self::MAX_VARIANTS],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/'],
            'variants.*.price' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PRICE],
            'variants.*.compare_at_price' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PRICE],
            'variants.*.cost_price' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_PRICE],
            'variants.*.stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.is_active' => ['boolean'],
            'variants.*.options' => ['array'],
            'default_variant' => ['nullable', 'integer', 'min:0'],
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'image_order' => ['nullable', 'array'],
            'image_order.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'variants.required' => 'Add at least one variant.',
            'variants.*.sku.regex' => 'The SKU may only contain letters, digits, dots, dashes and underscores.',
            'axes.max' => 'Variants can differ by at most '.self::MAX_AXES.' options.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name.vi' => 'name (Vietnamese)',
            'name.en' => 'name (English)',
            'slug.vi' => 'slug (Vietnamese)',
            'slug.en' => 'slug (English)',
            'category_id' => 'category',
            'brand_id' => 'brand',
            'warranty_months' => 'warranty',
            'variants.*.sku' => 'SKU',
            'variants.*.price' => 'price',
            'variants.*.compare_at_price' => 'compare-at price',
            'variants.*.cost_price' => 'cost price',
            'variants.*.stock' => 'stock',
            'images.*' => 'image',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return; // the checks below rely on the basic shape being valid
            }

            $errors = $validator->errors();
            /** @var Product|null $product */
            $product = $this->route('product');
            $category = $this->category();
            $specs = $category->specs->keyBy('id');
            $axes = $this->input('axes', []);
            $rows = $this->input('variants');

            // Axes: select specs of the chosen category.
            foreach ($axes as $axisId) {
                $spec = $specs->get($axisId);
                if (! $spec || $spec->type !== AttributeType::Select) {
                    $errors->add('axes', 'Variant options must be select specs of the chosen category.');

                    return;
                }
            }
            if (! $axes && count($rows) > 1) {
                $errors->add('variants', 'Choose the options the variants differ by (e.g. storage, color) to sell more than one variant.');
            }

            $this->validateVariantRows($errors, $rows, $axes, $specs, $product);
            $this->validateSpecs($errors, $specs, $axes);
            $this->validateImages($errors, $product);

            $default = (int) ($this->input('default_variant') ?? 0);
            if ($default >= count($rows)) {
                $errors->add('default_variant', 'Choose which variant is the default.');
            }
            if ($this->input('status') === ProductStatus::Active->value && ! collect($rows)->contains('is_active', true)) {
                $errors->add('status', 'An active product needs at least one active variant.');
            }

            if ($product) {
                $this->validateSerialTracking($errors, $product, $rows);
            }
        }];
    }

    private function validateVariantRows($errors, array $rows, array $axes, Collection $specs, ?Product $product): void
    {
        $ownIds = $product ? $product->variants()->pluck('id') : collect();
        $keptIds = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id);

        if ($keptIds->diff($ownIds)->isNotEmpty()) {
            $errors->add('variants', 'One of the variants does not belong to this product.');

            return;
        }

        // SKUs: unique in the form and among other variants (this product's removed variants are deleted first).
        $removedIds = $ownIds->diff($keptIds);
        $taken = ProductVariant::whereIn('sku', collect($rows)->pluck('sku'))
            ->whereNotIn('id', $removedIds)
            ->pluck('id', 'sku');
        $seenSkus = [];
        $seenCombos = [];

        foreach ($rows as $i => $row) {
            if (isset($seenSkus[$row['sku']])) {
                $errors->add("variants.$i.sku", 'This SKU is used by another row.');
            } elseif (isset($taken[$row['sku']]) && (int) $taken[$row['sku']] !== (int) ($row['id'] ?? 0)) {
                $errors->add("variants.$i.sku", 'This SKU is already used by another variant.');
            }
            $seenSkus[$row['sku']] = true;

            if ($row['compare_at_price'] !== null && $row['compare_at_price'] <= $row['price']) {
                $errors->add("variants.$i.compare_at_price", 'The compare-at price must be higher than the price.');
            }

            $combo = [];
            foreach ($axes as $axisId) {
                $valueId = (int) ($row['options'][$axisId] ?? 0);
                $spec = $specs->get($axisId);
                if (! $spec->values->contains('id', $valueId)) {
                    $errors->add("variants.$i.options", 'Choose a '.Str::lower($spec->getTranslation('name', 'en')).' for this variant.');

                    continue 2;
                }
                $combo[] = $valueId;
            }
            $key = implode('-', $combo);
            if ($axes && isset($seenCombos[$key])) {
                $errors->add("variants.$i.options", 'Another variant already has these options.');
            }
            $seenCombos[$key] = true;
        }

        // Removed variants must not have IMEIs or orders.
        $locked = ProductVariant::whereKey($removedIds)
            ->where(fn ($query) => $query->whereHas('serials')
                ->orWhereExists(fn ($sub) => $sub->from('order_items')->whereColumn('order_items.product_variant_id', 'product_variants.id')))
            ->pluck('sku');
        if ($locked->isNotEmpty()) {
            $errors->add('variants', 'These variants have IMEIs or orders and cannot be removed (deactivate them instead): '.$locked->implode(', ').'.');
        }
    }

    private function validateSpecs($errors, Collection $specs, array $axes): void
    {
        $input = (array) $this->input('specs', []);

        foreach ($specs as $spec) {
            if (in_array($spec->id, $axes, true)) {
                continue; // set per variant
            }
            $row = (array) ($input[$spec->id] ?? []);
            $name = $spec->getTranslation('name', 'en');
            $text = (array) ($row['text'] ?? []);
            $vi = trim((string) ($text['vi'] ?? ''));

            $filled = match ($spec->type) {
                AttributeType::Select => filled($row['value_id'] ?? null),
                default => $vi !== '',
            };

            if (! $filled) {
                if ($spec->pivot->is_required) {
                    $errors->add("specs.{$spec->id}", "The {$name} spec is required.");
                }

                continue;
            }

            $error = match ($spec->type) {
                AttributeType::Select => $spec->values->contains('id', (int) $row['value_id']) ? null : "Choose a valid {$name}.",
                AttributeType::Number => is_numeric($vi) ? null : "The {$name} spec must be a number.",
                AttributeType::Boolean => in_array($vi, ['0', '1'], true) ? null : "Choose yes or no for {$name}.",
                AttributeType::Text => mb_strlen($vi) > 255 || mb_strlen((string) ($text['en'] ?? '')) > 255 ? "The {$name} spec may not be longer than 255 characters." : null,
            };
            if ($error) {
                $errors->add("specs.{$spec->id}", $error);
            }
        }
    }

    private function validateImages($errors, ?Product $product): void
    {
        $ownIds = $product ? $product->getMedia('images')->pluck('id') : collect();
        $referenced = collect($this->input('remove_images', []))->merge($this->input('image_order', []))->map(fn ($id) => (int) $id);

        if ($referenced->diff($ownIds)->isNotEmpty()) {
            $errors->add('images', 'One of the images does not belong to this product.');

            return;
        }

        $remaining = $ownIds->count() - $ownIds->intersect($this->input('remove_images', []))->count();
        if ($remaining + count($this->file('images', [])) > self::MAX_IMAGES) {
            $errors->add('images', 'A product can have at most '.self::MAX_IMAGES.' images.');
        }
    }

    /**
     * Serial-tracked variants take their stock from in-stock IMEIs.
     * Turning tracking on needs stock to already match the IMEIs; turning it off needs no IMEIs left in stock.
     */
    private function validateSerialTracking($errors, Product $product, array $rows): void
    {
        $tracking = $this->input('track_serial');

        if ($tracking === $product->track_serial) {
            return;
        }

        $variantIds = $product->variants()->pluck('id');

        if (! $tracking) {
            $inStock = ProductSerial::whereIn('product_variant_id', $variantIds)
                ->whereIn('status', [SerialStatus::InStock, SerialStatus::Reserved])->exists();
            if ($inStock) {
                $errors->add('track_serial', 'IMEI tracking cannot be turned off while IMEIs are in stock.');
            }

            return;
        }

        $serials = ProductSerial::whereIn('product_variant_id', $variantIds)->where('status', SerialStatus::InStock)
            ->groupBy('product_variant_id')->select('product_variant_id', DB::raw('count(*) as total'))
            ->pluck('total', 'product_variant_id');
        $mismatched = $product->variants()->get()
            ->filter(fn (ProductVariant $variant) => $variant->stock !== (int) ($serials[$variant->id] ?? 0))
            ->pluck('sku');
        if ($mismatched->isNotEmpty()) {
            $errors->add('track_serial', 'Set the stock of these variants to 0 before turning on IMEI tracking, then add their IMEIs: '.$mismatched->implode(', ').'.');
        }
    }

    /** The chosen category with its specs and their options. */
    public function category(): Category
    {
        return $this->categoryWithSpecs ??= Category::with('specs.values')->findOrFail($this->input('category_id'));
    }

    public function productData(): array
    {
        $data = [];
        foreach (array_keys(self::TRANSLATED) as $field) {
            $data[$field] = array_filter((array) $this->validated($field, []), 'filled');
        }

        return $data + [
            'slug' => $this->validated('slug'),
            'category_id' => $this->validated('category_id'),
            'brand_id' => $this->validated('brand_id'),
            'status' => $this->validated('status'),
            'is_featured' => $this->validated('is_featured'),
            'track_serial' => $this->validated('track_serial'),
            'warranty_months' => $this->validated('warranty_months'),
        ];
    }

    /**
     * Product-level spec rows for the chosen category (axes and blank values left out).
     *
     * @return list<array{attribute_id: int, attribute_value_id: ?int, value: ?array}>
     */
    public function specRows(): array
    {
        $input = (array) $this->input('specs', []);
        $axes = $this->validated('axes', []);
        $rows = [];

        foreach ($this->category()->specs as $spec) {
            if (in_array($spec->id, $axes, true)) {
                continue;
            }
            $row = (array) ($input[$spec->id] ?? []);
            $text = array_map(fn ($v) => trim((string) $v), (array) ($row['text'] ?? []));

            if ($spec->type === AttributeType::Select) {
                if (filled($row['value_id'] ?? null)) {
                    $rows[] = ['attribute_id' => $spec->id, 'attribute_value_id' => (int) $row['value_id'], 'value' => null];
                }
            } elseif (($text['vi'] ?? '') !== '') {
                $value = $spec->type === AttributeType::Text ? array_filter($text, 'filled') : ['vi' => $text['vi']];
                $rows[] = ['attribute_id' => $spec->id, 'attribute_value_id' => null, 'value' => array_intersect_key($value, ['vi' => 1, 'en' => 1])];
            }
        }

        return $rows;
    }

    /** @return list<array{id: ?int, sku: string, price: int, compare_at_price: ?int, cost_price: ?int, stock: int, is_active: bool, is_default: bool, options: list<int>}> */
    public function variantRows(): array
    {
        $axes = $this->validated('axes', []);
        $default = (int) ($this->validated('default_variant') ?? 0);

        return collect($this->validated('variants'))->map(fn (array $row, int $i) => [
            'id' => filled($row['id'] ?? null) ? (int) $row['id'] : null,
            'sku' => $row['sku'],
            'price' => $row['price'],
            'compare_at_price' => $row['compare_at_price'],
            'cost_price' => $row['cost_price'],
            'stock' => (int) ($row['stock'] ?? 0),
            'is_active' => $row['is_active'],
            'is_default' => $i === $default,
            'options' => array_map(fn ($axisId) => (int) $row['options'][$axisId], $axes),
        ])->all();
    }
}
