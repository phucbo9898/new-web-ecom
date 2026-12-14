<?php

namespace App\Services;

use App\Enums\CompareResult;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ProductFilters;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;

/**
 * The customer's comparison list: up to MAX products of one category, kept in the session
 * (works for guests, survives a language switch). Only Product::visible() products are kept.
 */
class CompareService
{
    public const MAX = 3;

    public const SUGGESTION_LIMIT = 8;

    private const SESSION_KEY = 'compare';

    public function __construct(
        private Session $session,
        private ProductDetailService $detail,
        private ProductListingService $listing,
    ) {}

    /** @return list<int> product ids, in the order they were added */
    public function ids(): array
    {
        $ids = $this->session->get(self::SESSION_KEY, []);

        return is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
    }

    /**
     * The listed products that are still visible, in the order they were added (with card data).
     * Products hidden or deleted since they were added are dropped from the list.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        $ids = $this->ids();
        if ($ids === []) {
            return new Collection;
        }

        $found = Product::query()->visible()->withCardData()->with('category')->whereKey($ids)->get()->keyBy('id');
        $products = new Collection(array_values(array_filter(array_map(fn (int $id) => $found[$id] ?? null, $ids))));

        if ($products->modelKeys() !== $this->session->get(self::SESSION_KEY)) {
            $this->store($products->modelKeys());
        }

        return $products;
    }

    /** $replace starts a new list with this product (used when it is from another category). */
    public function add(Product $product, bool $replace = false): CompareResult
    {
        $products = $this->products();

        if ($products->contains('id', $product->id)) {
            return CompareResult::AlreadyAdded;
        }
        if ($replace) {
            $this->store([$product->id]);

            return CompareResult::Added;
        }
        if ($products->isNotEmpty() && $products->first()->category_id !== $product->category_id) {
            return CompareResult::OtherCategory;
        }
        if ($products->count() >= self::MAX) {
            return CompareResult::Full;
        }

        $this->store([...$products->modelKeys(), $product->id]);

        return CompareResult::Added;
    }

    public function remove(int $productId): void
    {
        $this->store(array_values(array_diff($this->ids(), [$productId])));
    }

    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    /**
     * What the compare bar and buttons need, also returned as JSON after each change.
     *
     * @return list<array{id: int, name: string, image: string, url: string, remove_url: string}>
     */
    public function summary(?Collection $products = null): array
    {
        return ($products ?? $this->products())->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'image' => $product->getFirstMediaUrl('images', 'thumb'),
            'url' => route('products.show', $product->slug),
            'remove_url' => route('compare.destroy', $product->id),
        ])->values()->all();
    }

    /**
     * Products the picker offers to add: visible, in the listed products' category (any category when the
     * list is empty), not already listed, matching the keyword like the shop search does. Closest in price
     * to the listed products first, then best sellers.
     *
     * @return array{category: ?string, full: bool, items: list<array{id: int, name: string, brand: string, image: string, price: string, from: bool, in_stock: bool, url: string, add_url: string}>}
     */
    public function suggestions(mixed $keyword): array
    {
        $listed = $this->products();
        $filters = ProductFilters::fromArray(['q' => $keyword]);

        if ($listed->count() >= self::MAX) {
            return ['category' => $listed->first()->category->name, 'full' => true, 'items' => []];
        }

        $query = $this->listing->baseQuery($filters)->withCardData()
            ->whereKeyNot($listed->modelKeys())
            ->take(self::SUGGESTION_LIMIT);

        if ($listed->isNotEmpty()) {
            $reference = (int) round($listed->avg(fn (Product $p) => $p->cheapestVariant?->price ?? 0));
            $price = ProductVariant::query()->selectRaw('min(price)')
                ->whereColumn('product_variants.product_id', 'products.id')->where('is_active', true)->toBase();
            $query->where('category_id', $listed->first()->category_id)
                ->orderByRaw('abs(cast(('.$price->toSql().') as signed) - ?)', [...$price->getBindings(), $reference]);
        } else {
            $query->orderByDesc('is_featured');
        }

        $items = $query->orderByDesc('sold_count')->orderByDesc('id')->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => (string) $product->brand?->name,
                'image' => $product->getFirstMediaUrl('images', 'thumb'),
                'price' => $product->cheapestVariant ? format_vnd($product->cheapestVariant->price) : '',
                'from' => $product->active_variants_count > 1,
                'in_stock' => (bool) $product->in_stock,
                'url' => route('products.show', $product->slug),
                'add_url' => route('compare.store', $product->id),
            ])->values()->all();

        return ['category' => $listed->first()?->category->name, 'full' => false, 'items' => $items];
    }

    /**
     * The comparison table: one row per property, one value per product ('' when a product has none).
     * `same` is true when every product has the same value (the page can hide those rows).
     *
     * @param  Collection<int, Product>  $products  from products()
     * @return list<array{group: string, label: string, values: list<string>, same: bool}>
     */
    public function rows(Collection $products): array
    {
        if ($products->isEmpty()) {
            return [];
        }

        $products->load([
            'variants' => fn ($query) => $query->where('is_active', true)->with('options'),
            'attributeValues' => fn ($query) => $query->with(['attribute', 'attributeValue']),
        ]);

        $rows = [];
        $add = function (string $group, string $label, array $values) use (&$rows) {
            if (implode('', $values) === '') {
                return; // nobody has a value: nothing to compare
            }
            $rows[] = ['group' => $group, 'label' => $label, 'values' => $values, 'same' => count(array_unique($values)) === 1];
        };

        $add('general', __('Price'), $products->map(fn (Product $p) => $p->cheapestVariant
            ? ($p->active_variants_count > 1 ? __('From').' ' : '').format_vnd($p->cheapestVariant->price)
            : '')->all());
        $add('general', __('Brand'), $products->map(fn (Product $p) => (string) $p->brand?->name)->all());
        $add('general', __('Rating'), $products->map(fn (Product $p) => $p->approved_reviews_count
            ? round((float) $p->approved_reviews_avg_rating, 1).'/5 ('.trans_choice(':count review|:count reviews', $p->approved_reviews_count, ['count' => $p->approved_reviews_count]).')'
            : '')->all());
        $add('general', __('Warranty'), $products->map(fn (Product $p) => $p->warranty_months
            ? trans_choice(':count month|:count months', $p->warranty_months, ['count' => $p->warranty_months])
            : '')->all());
        $add('general', __('Availability'), $products->map(fn (Product $p) => $p->in_stock ? __('In stock') : __('Out of stock'))->all());

        // Variant options (Storage, Color...): the values each product is sold in.
        $optionGroups = $products->map(fn (Product $p) => collect($this->detail->optionGroups($p->variants))->keyBy(fn ($g) => $g['attribute']->id));
        $attributes = $optionGroups->flatMap(fn ($groups) => $groups->map(fn ($g) => $g['attribute']))
            ->unique('id')->sortBy([['sort_order', 'asc'], ['id', 'asc']]);
        foreach ($attributes as $attribute) {
            $add('options', $attribute->name, $optionGroups->map(fn ($groups) => isset($groups[$attribute->id])
                ? collect($groups[$attribute->id]['values'])->pluck('value')->implode(', ')
                : '')->all());
        }

        // Specs, in the order the category lists them (products without a value show a dash).
        $specs = $products->map(fn (Product $p) => $this->detail->specsByAttribute($p));
        $names = $specs->reduce(fn (array $carry, array $productSpecs) => $carry + array_map(fn ($pair) => $pair[0], $productSpecs), []);
        foreach ($names as $attributeId => $name) {
            $add('specs', $name, $specs->map(fn (array $productSpecs) => $productSpecs[$attributeId][1] ?? '')->all());
        }

        return $rows;
    }

    /** @param  list<int>  $ids */
    private function store(array $ids): void
    {
        $this->session->put(self::SESSION_KEY, array_values($ids));
    }
}
