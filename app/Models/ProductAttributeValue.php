<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/** Product-level spec: either a predefined option (attribute_value_id) or free text in `value`. */
#[Fillable(['product_id', 'attribute_id', 'attribute_value_id', 'value'])]
class ProductAttributeValue extends Model
{
    use HasTranslations;

    public array $translatable = ['value'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    public function attributeValue(): BelongsTo
    {
        return $this->belongsTo(AttributeValue::class);
    }

    public function displayValue(): string
    {
        return $this->attributeValue?->value ?? (string) $this->value;
    }
}
