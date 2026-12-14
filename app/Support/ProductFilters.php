<?php

namespace App\Support;

use App\Enums\ProductSort;

/**
 * Search, filter and sort options of the shop product listings, read from the query string.
 *
 * Parsing is lenient: these are shareable GET links, so malformed values are dropped
 * (the filter is simply not applied) instead of answering with a validation error.
 *
 *   q=iphone 256          keyword(s), every word must match
 *   brand[]=apple         brand slugs (any of them)
 *   price_min / price_max VND, inclusive, on the cheapest active variant
 *   rating=4              average approved rating of at least 4 stars
 *   in_stock=1            at least one active variant in stock
 *   spec[ram][]=3         attribute code => attribute value IDs (any value of one attribute, all attributes)
 *   sort=price_asc        see ProductSort
 */
final class ProductFilters
{
    public const MAX_QUERY_LENGTH = 100;

    public const MAX_WORDS = 5;

    public const MAX_ITEMS = 20;

    /** Preset price ranges in VND for the filter sidebar: [min, max], null = open-ended. */
    public const PRICE_RANGES = [
        [null, 5_000_000],
        [5_000_000, 10_000_000],
        [10_000_000, 20_000_000],
        [20_000_000, 30_000_000],
        [30_000_000, null],
    ];

    /**
     * @param  list<string>  $brands
     * @param  array<string, list<int>>  $specs
     */
    public function __construct(
        public readonly string $q = '',
        public readonly array $brands = [],
        public readonly ?int $priceMin = null,
        public readonly ?int $priceMax = null,
        public readonly ?int $rating = null,
        public readonly bool $inStock = false,
        public readonly array $specs = [],
        public readonly ProductSort $sort = ProductSort::Featured,
    ) {}

    public static function fromArray(array $input): self
    {
        $min = self::parseMoney($input['price_min'] ?? null);
        $max = self::parseMoney($input['price_max'] ?? null);
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);

        return new self(
            q: self::parseKeyword($input['q'] ?? null),
            brands: self::parseSlugs($input['brand'] ?? []),
            priceMin: $min,
            priceMax: $max,
            rating: $rating === false ? null : $rating,
            inStock: filter_var($input['in_stock'] ?? false, FILTER_VALIDATE_BOOLEAN),
            specs: self::parseSpecs($input['spec'] ?? []),
            sort: ProductSort::fromInput($input['sort'] ?? null),
        );
    }

    /** @return list<string> the keyword split into words (at most MAX_WORDS) */
    public function words(): array
    {
        return $this->q === '' ? [] : array_slice(explode(' ', $this->q), 0, self::MAX_WORDS);
    }

    /** Whether any filter other than the keyword and the sort order is applied. */
    public function hasFilters(): bool
    {
        return $this->brands || $this->priceMin !== null || $this->priceMax !== null
            || $this->rating !== null || $this->inStock || $this->specs;
    }

    /** The canonical query string parameters (defaults left out). */
    public function query(): array
    {
        return array_filter([
            'q' => $this->q,
            'brand' => $this->brands,
            'price_min' => $this->priceMin,
            'price_max' => $this->priceMax,
            'rating' => $this->rating,
            'in_stock' => $this->inStock ? 1 : null,
            'spec' => $this->specs,
            'sort' => $this->sort === ProductSort::default() ? null : $this->sort->value,
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * Query parameters without one filter, for the "remove filter" chips.
     * $key is a parameter name ("brand", "price", "rating", "in_stock", "spec.ram", "q");
     * with $value only that one item of a list is removed.
     */
    public function queryWithout(string $key, string|int|null $value = null): array
    {
        $query = $this->query();

        if ($key === 'price') {
            unset($query['price_min'], $query['price_max']);
        } elseif (str_starts_with($key, 'spec.')) {
            $code = substr($key, 5);
            $remaining = $value === null ? [] : array_values(array_diff($query['spec'][$code] ?? [], [(int) $value]));
            if ($remaining) {
                $query['spec'][$code] = $remaining;
            } else {
                unset($query['spec'][$code]);
            }
            if (empty($query['spec'])) {
                unset($query['spec']);
            }
        } elseif ($value !== null && is_array($query[$key] ?? null)) {
            $query[$key] = array_values(array_diff($query[$key], [$value]));
            if (! $query[$key]) {
                unset($query[$key]);
            }
        } else {
            unset($query[$key]);
        }

        return $query;
    }

    /** Query parameters with every filter removed (keyword and sort order kept). */
    public function queryWithoutFilters(): array
    {
        return array_intersect_key($this->query(), array_flip(['q', 'sort']));
    }

    private static function parseKeyword(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return trim(mb_substr($value, 0, self::MAX_QUERY_LENGTH));
    }

    private static function parseMoney(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (! is_string($value)) {
            return null;
        }
        // Allow thousands separators people type: "5.000.000", "5,000,000", "5 000 000".
        $digits = str_replace(['.', ',', ' '], '', trim($value));
        if ($digits === '' || ! ctype_digit($digits) || strlen($digits) > 12) {
            return null;
        }

        return (int) $digits;
    }

    /** @return list<string> */
    private static function parseSlugs(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];
        $slugs = array_filter($values, fn ($slug) => is_string($slug) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug));

        return array_slice(array_values(array_unique($slugs)), 0, self::MAX_ITEMS);
    }

    /** @return array<string, list<int>> */
    private static function parseSpecs(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $specs = [];
        foreach ($value as $code => $ids) {
            if (! is_string($code) || ! preg_match('/^[a-z0-9_]+$/', $code)) {
                continue;
            }
            $ids = array_filter(is_array($ids) ? $ids : [$ids], fn ($id) => is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0);
            $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MAX_ITEMS);
            if ($ids) {
                $specs[$code] = $ids;
            }
            if (count($specs) >= self::MAX_ITEMS) {
                break;
            }
        }
        ksort($specs);

        return $specs;
    }
}
