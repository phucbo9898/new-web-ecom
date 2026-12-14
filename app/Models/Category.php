<?php

namespace App\Models;

use App\Models\Concerns\AdminSearchable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

#[Fillable(['parent_id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'icon', 'is_active', 'sort_order'])]
class Category extends Model implements HasMedia
{
    use AdminSearchable, HasFactory, HasTranslations, InteractsWithMedia;

    public array $translatable = ['name', 'slug', 'description', 'meta_title', 'meta_description'];

    /** Admin search: name in any locale, or the slug for accent-free input. */
    protected array $searchable = ['name'];

    protected array $searchableSlugs = ['slug'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** Spec definitions used by products in this category. */
    public function specs(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class)
            ->withPivot(['is_required', 'sort_order'])
            ->orderByPivot('sort_order');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * IDs of every category below this one (children, grandchildren...).
     *
     * @return list<int>
     */
    public function descendantIds(): array
    {
        $parents = self::query()->whereNotNull('parent_id')->pluck('parent_id', 'id');
        $ids = [];
        $queue = [$this->id];

        while ($queue) {
            $current = array_shift($queue);
            foreach ($parents as $id => $parentId) {
                if ($parentId === $current && ! in_array($id, $ids, true)) {
                    $ids[] = $id;
                    $queue[] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * All categories in tree order (parents first, then their children), each with a `depth` attribute.
     *
     * @param  list<int>  $except  IDs to leave out together with their subtrees
     * @return list<self>
     */
    public static function tree(array $except = [], array $with = [], array $withCount = []): array
    {
        $byParent = self::query()->with($with)->withCount($withCount)
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('parent_id');
        $result = [];

        $walk = function (?int $parentId, int $depth) use (&$walk, &$result, $byParent, $except) {
            foreach ($byParent->get($parentId ?? '', []) as $category) {
                if (in_array($category->id, $except, true)) {
                    continue;
                }
                $category->depth = $depth;
                $result[] = $category;
                $walk($category->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return $result;
    }

    /**
     * IDs of the categories shown in the shop: active, below active parents only
     * (hiding a category hides its whole subtree).
     *
     * @return list<int>
     */
    public static function visibleIds(): array
    {
        $byParent = self::query()->get(['id', 'parent_id', 'is_active'])->groupBy('parent_id');
        $ids = [];
        $walk = function (?int $parentId) use (&$walk, &$ids, $byParent) {
            foreach ($byParent->get($parentId ?? '', []) as $category) {
                if ($category->is_active) {
                    $ids[] = $category->id;
                    $walk($category->id);
                }
            }
        };
        $walk(null);

        return $ids;
    }

    /**
     * Parents of this category from the top down (for breadcrumbs).
     *
     * @return list<self>
     */
    public function ancestors(): array
    {
        $ancestors = [];
        $parentId = $this->parent_id;
        while ($parentId && count($ancestors) < 10) {
            $parent = self::find($parentId);
            if (! $parent) {
                break;
            }
            array_unshift($ancestors, $parent);
            $parentId = $parent->parent_id;
        }

        return $ancestors;
    }

    /** Whether this category and all its parents are active. */
    public function isVisible(): bool
    {
        return in_array($this->id, self::visibleIds(), true);
    }

    /** Find by slug in the given locale (slugs are translated). */
    public function scopeWhereSlug(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('slug->'.($locale ?? app()->getLocale()), $slug);
    }
}
