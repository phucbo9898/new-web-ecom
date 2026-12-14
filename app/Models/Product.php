<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Concerns\AdminSearchable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * A product is never sold directly: customers buy a ProductVariant (price, stock, SKU).
 * Every product has at least one variant; the one flagged is_default is shown first.
 */
#[Fillable([
    'category_id', 'brand_id', 'name', 'slug', 'short_description', 'description',
    'meta_title', 'meta_description', 'status', 'is_featured', 'track_serial', 'warranty_months',
])]
class Product extends Model implements HasMedia
{
    use AdminSearchable, HasFactory, HasTranslations, InteractsWithMedia, SoftDeletes;

    public array $translatable = ['name', 'slug', 'short_description', 'description', 'meta_title', 'meta_description'];

    /** Admin search: name in any locale, or the slug for accent-free input (SKUs are searched by the controller). */
    protected array $searchable = ['name'];

    protected array $searchableSlugs = ['slug'];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'track_serial' => 'boolean',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->width(400)->height(400)->nonQueued();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /** The cheapest active variant: the "from" price shown, filtered and sorted on in the shop listings. */
    public function cheapestVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->ofMany(
            ['price' => 'min', 'id' => 'min'],
            fn (Builder $query) => $query->where('is_active', true),
        );
    }

    /** Non-variant specs (chip, screen, battery...). */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->reviews()->where('status', ReviewStatus::Approved);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /**
     * Shown in the shop: active, with at least one active variant (something to buy),
     * in a category that is visible (it and all its parents are active).
     */
    public function scopeVisible(Builder $query): void
    {
        $query->active()
            ->whereIn('category_id', Category::visibleIds())
            ->whereHas('variants', fn (Builder $q) => $q->where('is_active', true));
    }

    /** What the shop's product card shows: brand, image, cheapest price, rating and stock. */
    public function scopeWithCardData(Builder $query): void
    {
        $query->with(['brand', 'cheapestVariant', 'media'])
            ->withAvg('approvedReviews', 'rating')
            ->withCount([
                'approvedReviews',
                'variants as active_variants_count' => fn (Builder $q) => $q->where('is_active', true),
            ])
            ->withExists(['variants as in_stock' => fn (Builder $q) => $q->where('is_active', true)->where('stock', '>', 0)]);
    }

    /** Find by slug in the given locale (slugs are translated). */
    public function scopeWhereSlug(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('slug->'.($locale ?? app()->getLocale()), $slug);
    }
}
