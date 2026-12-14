<?php

namespace App\Enums;

/** Sort orders of the shop product listings (`?sort=`). */
enum ProductSort: string
{
    case Featured = 'featured';
    case BestSelling = 'best_selling';
    case Newest = 'newest';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case Rating = 'rating';

    public function label(): string
    {
        return match ($this) {
            self::Featured => __('Featured'),
            self::BestSelling => __('Best selling'),
            self::Newest => __('Newest'),
            self::PriceAsc => __('Price: low to high'),
            self::PriceDesc => __('Price: high to low'),
            self::Rating => __('Top rated'),
        };
    }

    public static function default(): self
    {
        return self::Featured;
    }

    /** Unknown or missing values fall back to the default order instead of failing. */
    public static function fromInput(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::default()) : self::default();
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
