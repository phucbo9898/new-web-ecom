<?php

namespace App\Enums;

/** Outcome of a change to the cart. Limited* changed the cart but not to the quantity asked for. */
enum CartResult: string
{
    case Added = 'added';
    case Updated = 'updated';
    case Removed = 'removed';
    case LimitedByStock = 'limited_by_stock';
    case LimitedByMax = 'limited_by_max';
    case OutOfStock = 'out_of_stock';
    case Unavailable = 'unavailable';

    /** False when nothing could be put in the cart (answered with 422). */
    public function ok(): bool
    {
        return $this !== self::OutOfStock && $this !== self::Unavailable;
    }

    /** success | warning | error, for the toast colour. */
    public function level(): string
    {
        return match ($this) {
            self::Added, self::Updated, self::Removed => 'success',
            self::LimitedByStock, self::LimitedByMax => 'warning',
            self::OutOfStock, self::Unavailable => 'error',
        };
    }
}
