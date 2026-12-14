<?php

namespace App\Enums;

use App\Services\CompareService;

/** Outcome of adding a product to the comparison list. */
enum CompareResult: string
{
    case Added = 'added';
    case AlreadyAdded = 'already_added';
    case Full = 'full';
    case OtherCategory = 'other_category';

    public function ok(): bool
    {
        return $this === self::Added || $this === self::AlreadyAdded;
    }

    public function message(): string
    {
        return match ($this) {
            self::Added => __('Added to the comparison.'),
            self::AlreadyAdded => __('This product is already in the comparison.'),
            self::Full => __('You can compare up to :max products. Remove one to add another.', ['max' => CompareService::MAX]),
            self::OtherCategory => __('Only products in the same category can be compared.'),
        };
    }
}
