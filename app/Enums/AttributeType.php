<?php

namespace App\Enums;

enum AttributeType: string
{
    case Select = 'select';
    case Text = 'text';
    case Number = 'number';
    case Boolean = 'boolean';

    public function label(): string
    {
        return match ($this) {
            self::Select => __('Select'),
            self::Text => __('Text'),
            self::Number => __('Number'),
            self::Boolean => __('Yes/No'),
        };
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
