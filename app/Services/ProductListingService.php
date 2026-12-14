<?php

namespace App\Services;

use App\Enums\AttributeType;
use App\Enums\ProductSort;
use App\Enums\ReviewStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Support\ProductFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shop product listings (all products, search results, a category): keyword search,
 * filters, sorting, pagination and the filter options ("facets") shown beside the results.
 *
 * Prices are the cheapest active variant's price, so what is filtered and sorted on is
 * the price the product card shows.
 */
class ProductListingService
{
    public const PER_PAGE = 12;

    /**
     * @return array{
     *     products: LengthAwarePaginator,
     *     brands: Collection<int, Brand>,
     *     specs: Collection<int, Attribute>,
     *     categories: Collection<int, Category>,
     * }
     */
    public function listing(ProductFilters $filters, ?Category $category = null): array
    {
        $specs = $this->filterableSpecs($category);
        $base = $this->baseQuery($filters, $category);

        $products = $this->applyFilters(clone $base, $filters, $specs);
        $this->applySort($products, $filters->sort);

        return [
            'products' => $products->withCardData()->paginate(self::PER_PAGE)->withQueryString(),
            'brands' => Brand::active()
                ->whereIn('id', (clone $base)->select('brand_id'))
                ->orderBy('sort_order')->orderBy('name')
                ->get(),
            'specs' => $this->withUsedValues($specs, $base),
            'categories' => $category
                ? $category->children()->whereIn('id', Category::visibleIds())->get()
                : Category::query()->whereIn('id', (clone $base)->select('category_id'))->orderBy('sort_order')->get(),
        ];
    }

    /** Visible products in the category (and its subcategories) that match every word of the keyword. */
    public function baseQuery(ProductFilters $filters, ?Category $category = null): Builder
    {
        $query = Product::query()->visible();

        if ($category) {
            $query->whereIn('category_id', [$category->id, ...$category->descendantIds()]);
        }

        // Each word must match the product's name, brand, category, or an active variant's option or SKU:
        // "iphone 256", "tai nghe sony". Accent-free input matches through the slugs.
        foreach ($filters->words() as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->search($word)
                ->orWhereHas('brand', fn (Builder $b) => $b->search($word))
                ->orWhereHas('category', fn (Builder $c) => $c->search($word))
                ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where(fn (Builder $v) => $v
                    ->where('sku', 'like', $like)
                    ->orWhereHas('options', fn (Builder $o) => $o->search($word)))));
        }

        return $query;
    }

    /**
     * @param  Collection<int, Attribute>  $specs  the filterable specs; spec filters on other attributes are ignored
     */
    public function applyFilters(Builder $query, ProductFilters $filters, Collection $specs): Builder
    {
        if ($filters->brands) {
            $query->whereHas('brand', fn (Builder $q) => $q->whereIn('slug', $filters->brands));
        }

        if ($filters->priceMin !== null) {
            $query->where($this->minPriceSubquery(), '>=', $filters->priceMin);
        }
        if ($filters->priceMax !== null) {
            $query->where($this->minPriceSubquery(), '<=', $filters->priceMax);
        }

        if ($filters->rating !== null) {
            $query->where($this->averageRatingSubquery(), '>=', $filters->rating);
        }

        if ($filters->inStock) {
            $query->whereHas('variants', fn (Builder $q) => $q->where('is_active', true)->where('stock', '>', 0));
        }

        // Any of the chosen values of one attribute, and every attribute: RAM 8GB or 12GB, and 256GB.
        $specsByCode = $specs->keyBy('code');
        foreach ($filters->specs as $code => $valueIds) {
            $attribute = $specsByCode->get($code);
            if (! $attribute) {
                continue;
            }
            $valueIds = $attribute->values()->whereIn('id', $valueIds)->pluck('id')->all();
            if (! $valueIds) {
                continue;
            }

            $query->where(fn (Builder $q) => $q
                ->whereHas('attributeValues', fn (Builder $v) => $v->whereIn('attribute_value_id', $valueIds))
                ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)
                    ->whereHas('options', fn (Builder $o) => $o->whereIn('attribute_values.id', $valueIds))));
        }

        return $query;
    }

    public function applySort(Builder $query, ProductSort $sort): Builder
    {
        match ($sort) {
            ProductSort::Featured => $query->orderByDesc('is_featured')->orderByDesc('sold_count'),
            ProductSort::BestSelling => $query->orderByDesc('sold_count'),
            ProductSort::Newest => $query->orderByDesc('created_at'),
            ProductSort::PriceAsc => $query->orderBy($this->minPriceSubquery()),
            ProductSort::PriceDesc => $query->orderByDesc($this->minPriceSubquery()),
            ProductSort::Rating => $query->orderByDesc($this->averageRatingSubquery())
                ->orderByDesc(Review::query()->selectRaw('count(*)')
                    ->whereColumn('reviews.product_id', 'products.id')
                    ->where('status', ReviewStatus::Approved)),
        };

        // Stable order across pages.
        return $query->orderByDesc('products.id');
    }

    /**
     * The category's specs that can be filtered on: select-type attributes marked filterable.
     * Other listings have no spec filters (specs differ between categories).
     *
     * @return Collection<int, Attribute>
     */
    public function filterableSpecs(?Category $category): Collection
    {
        if (! $category) {
            return new Collection;
        }

        return $category->specs()
            ->where('is_filterable', true)
            ->where('type', AttributeType::Select)
            ->get();
    }

    /**
     * Loads each spec's values that products in the base scope use (as a product spec or an active
     * variant's option), and drops specs with none: no options that would always give zero results.
     *
     * @param  Collection<int, Attribute>  $specs
     * @return Collection<int, Attribute>
     */
    private function withUsedValues(Collection $specs, Builder $base): Collection
    {
        if ($specs->isEmpty()) {
            return $specs;
        }

        $productIds = (clone $base)->select('products.id');
        $usedValueIds = DB::table('product_attribute_values')
            ->whereIn('product_id', $productIds)
            ->whereNotNull('attribute_value_id')
            ->select('attribute_value_id')
            ->union(
                DB::table('attribute_value_product_variant as o')
                    ->join('product_variants as v', 'v.id', '=', 'o.product_variant_id')
                    ->where('v.is_active', true)
                    ->whereIn('v.product_id', $productIds)
                    ->select('o.attribute_value_id')
            )
            ->pluck('attribute_value_id');

        $specs->load(['values' => fn ($q) => $q->whereIn('id', $usedValueIds)]);

        return $specs->filter(fn (Attribute $spec) => $spec->values->isNotEmpty())->values();
    }

    private function minPriceSubquery(): Builder
    {
        return ProductVariant::query()
            ->selectRaw('min(price)')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->where('is_active', true);
    }

    private function averageRatingSubquery(): Builder
    {
        return Review::query()
            ->selectRaw('avg(rating)')
            ->whereColumn('reviews.product_id', 'products.id')
            ->where('status', ReviewStatus::Approved);
    }
}
