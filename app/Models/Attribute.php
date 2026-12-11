<?php

namespace App\Models;

use App\Enums\AttributeType;
use App\Models\Concerns\AdminSearchable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Translatable\HasTranslations;

/** A spec definition, e.g. RAM, Storage, Color. Options live in AttributeValue. */
#[Fillable(['code', 'name', 'type', 'unit', 'is_filterable', 'sort_order'])]
class Attribute extends Model
{
    use AdminSearchable, HasFactory, HasTranslations;

    public array $translatable = ['name'];

    /** Admin search: name in any locale or the code. */
    protected array $searchable = ['name', 'code'];

    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'is_filterable' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class)->orderBy('sort_order')->orderBy('id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withPivot(['is_required', 'sort_order']);
    }

    /**
     * Products using each attribute, as product-level specs or as variant options
     * (soft-deleted products included: their rows still reference the attribute).
     *
     * @param  iterable<int>  $attributeIds
     * @return Collection<int, int> attribute_id => number of distinct products
     */
    public static function productCounts(iterable $attributeIds): Collection
    {
        $ids = collect($attributeIds)->all();

        $specs = DB::table('product_attribute_values')
            ->whereIn('attribute_id', $ids)
            ->select('attribute_id', 'product_id');

        $options = DB::table('attribute_value_product_variant as avpv')
            ->join('attribute_values as av', 'av.id', '=', 'avpv.attribute_value_id')
            ->join('product_variants as pv', 'pv.id', '=', 'avpv.product_variant_id')
            ->whereIn('av.attribute_id', $ids)
            ->select('av.attribute_id', 'pv.product_id');

        return DB::query()->fromSub($specs->union($options), 'used')
            ->groupBy('attribute_id')
            ->selectRaw('attribute_id, count(distinct product_id) as products')
            ->pluck('products', 'attribute_id')
            ->map(fn ($count) => (int) $count);
    }

    /** Whether any product or variant uses this attribute; then its type cannot change and it cannot be deleted. */
    public function isInUse(): bool
    {
        return self::productCounts([$this->id])->isNotEmpty();
    }

    /**
     * IDs of this attribute's values that a product spec or a variant option refers to.
     *
     * @return list<int>
     */
    public function usedValueIds(): array
    {
        $ids = $this->values()->pluck('id');

        return DB::table('attribute_value_product_variant')->whereIn('attribute_value_id', $ids)->pluck('attribute_value_id')
            ->merge(DB::table('product_attribute_values')->whereIn('attribute_value_id', $ids)->pluck('attribute_value_id'))
            ->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }
}
