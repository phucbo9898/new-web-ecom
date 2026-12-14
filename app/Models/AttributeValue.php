<?php

namespace App\Models;

use App\Models\Concerns\AdminSearchable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Translatable\HasTranslations;

#[Fillable(['attribute_id', 'value', 'color_hex', 'sort_order'])]
class AttributeValue extends Model
{
    use AdminSearchable, HasFactory, HasTranslations;

    public array $translatable = ['value'];

    /** Shop search matches variant options ("256GB", "Đen"). */
    protected array $searchable = ['value'];

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class);
    }
}
