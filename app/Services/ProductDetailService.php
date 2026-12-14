<?php

namespace App\Services;

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Support\Html;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Everything the shop's product page shows, for a product that is Product::visible(). */
class ProductDetailService
{
    public const REVIEWS_PER_PAGE = 10;

    public const RELATED_LIMIT = 8;

    /**
     * @param  mixed  $requestedVariant  the ?variant= query value (any input; bad values are ignored)
     * @return array<string, mixed>
     */
    public function detail(Product $product, mixed $requestedVariant = null): array
    {
        $product->load([
            'brand',
            'category',
            'media',
            'variants' => fn ($query) => $query->where('is_active', true)->with('options'),
            'attributeValues' => fn ($query) => $query->with(['attribute', 'attributeValue']),
        ]);

        $variants = $product->variants;

        return [
            'product' => $product,
            'breadcrumbs' => [...$product->category->ancestors(), $product->category],
            'images' => $product->getMedia('images'),
            'variants' => $variants,
            'selectedVariant' => $this->selectVariant($variants, $requestedVariant),
            'optionGroups' => $this->optionGroups($variants),
            'specs' => $this->specs($product),
            'description' => Html::sanitize($product->description),
            ...$this->reviews($product),
            'related' => Product::query()->visible()->withCardData()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->orderByDesc('sold_count')->latest('id')
                ->take(self::RELATED_LIMIT)->get(),
        ];
    }

    /**
     * The variant asked for in the URL if it is one of the active variants, else the default one,
     * else the cheapest.
     *
     * @param  Collection<int, ProductVariant>  $variants  active variants
     */
    public function selectVariant(Collection $variants, mixed $requested): ProductVariant
    {
        $requestedId = is_scalar($requested) ? filter_var($requested, FILTER_VALIDATE_INT) : false;

        return ($requestedId !== false ? $variants->firstWhere('id', $requestedId) : null)
            ?? $variants->firstWhere('is_default', true)
            ?? $variants->sortBy([['price', 'asc'], ['id', 'asc']])->first();
    }

    /**
     * The choices a customer picks a variant by (e.g. Storage: 128GB / 256GB, Color: Black / White),
     * built from the options of the active variants.
     *
     * @param  Collection<int, ProductVariant>  $variants
     * @return list<array{attribute: Attribute, values: list<AttributeValue>}>
     */
    public function optionGroups(Collection $variants): array
    {
        return $variants->flatMap->options
            ->unique('id')
            ->groupBy('attribute_id')
            ->map(fn (Collection $values) => [
                'attribute' => $values->first()->attribute,
                'values' => $values->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()->all(),
            ])
            ->sortBy([fn ($a, $b) => [$a['attribute']->sort_order, $a['attribute']->id] <=> [$b['attribute']->sort_order, $b['attribute']->id]])
            ->values()->all();
    }

    /**
     * Product-level specs as [name, value] rows, in the order the category lists its specs.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function specs(Product $product): array
    {
        return array_values($this->specsByAttribute($product));
    }

    /**
     * Same as specs(), keyed by attribute id (the compare page lines up products by it).
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function specsByAttribute(Product $product): array
    {
        $order = $product->category->specs()->pluck('attributes.id')->flip();

        return $product->attributeValues
            ->map(fn (ProductAttributeValue $row) => [$row, $this->specValue($row)])
            ->filter(fn (array $pair) => $pair[1] !== '')
            ->sortBy(fn (array $pair) => [
                $order[$pair[0]->attribute_id] ?? PHP_INT_MAX,
                $pair[0]->attribute->sort_order,
                $pair[0]->attribute_id,
            ])
            ->mapWithKeys(fn (array $pair) => [$pair[0]->attribute_id => [$pair[0]->attribute->name, $pair[1]]])
            ->all();
    }

    private function specValue(ProductAttributeValue $row): string
    {
        $attribute = $row->attribute;
        $value = trim($row->displayValue());

        if ($value === '') {
            return '';
        }

        return match ($attribute->type) {
            AttributeType::Boolean => $value === '1' ? __('Supported') : __('Not supported'),
            AttributeType::Number, AttributeType::Text => $attribute->unit && $row->attribute_value_id === null
                ? $value.' '.$attribute->unit
                : $value,
            default => $value,
        };
    }

    /** @return array{reviews: LengthAwarePaginator, ratingAverage: ?float, ratingCount: int, ratingBreakdown: array<int, int>} */
    private function reviews(Product $product): array
    {
        $counts = $product->approvedReviews()->toBase()
            ->selectRaw('rating, count(*) as total')->groupBy('rating')
            ->pluck('total', 'rating')->map(fn ($n) => (int) $n);

        $breakdown = [];
        foreach ([5, 4, 3, 2, 1] as $stars) {
            $breakdown[$stars] = $counts[$stars] ?? 0;
        }
        $total = array_sum($breakdown);
        $sum = array_sum(array_map(fn ($stars, $n) => $stars * $n, array_keys($breakdown), $breakdown));

        return [
            'reviews' => $product->approvedReviews()->with('user:id,name')
                ->latest()->latest('id')
                ->paginate(self::REVIEWS_PER_PAGE, pageName: 'reviews_page')
                ->fragment('reviews')
                ->withQueryString(),
            'ratingAverage' => $total ? round($sum / $total, 1) : null,
            'ratingCount' => $total,
            'ratingBreakdown' => $breakdown,
        ];
    }
}
