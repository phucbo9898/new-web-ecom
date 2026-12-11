<?php

namespace App\Enums;

enum SerialStatus: string
{
    case InStock = 'in_stock';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Returned = 'returned';
    case Defective = 'defective';

    public function label(): string
    {
        return match ($this) {
            self::InStock => __('In stock'),
            self::Reserved => __('Reserved'),
            self::Sold => __('Sold'),
            self::Returned => __('Returned'),
            self::Defective => __('Defective'),
        };
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
