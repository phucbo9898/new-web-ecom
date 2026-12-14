<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Keyword search: `Model::search($term)`, for admin list screens and the shop search.
 *
 * The model lists its columns in `$searchable`. Translated (JSON) columns are matched in every
 * supported locale; matching ignores case. Typing without Vietnamese accents ("dien thoai") also
 * works for columns listed in `$searchableSlugs`, which are compared with the slugified term.
 */
trait AdminSearchable
{
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $slug = Str::slug($term);
        $translatable = property_exists($this, 'translatable') ? $this->translatable : [];

        $query->where(function (Builder $query) use ($like, $slug, $translatable) {
            foreach ($this->searchable ?? [] as $column) {
                if (in_array($column, $translatable, true)) {
                    foreach (config('app.supported_locales') as $locale) {
                        // JSON values use a binary collation; convert so LIKE ignores case.
                        $query->orWhereRaw(
                            "json_unquote(json_extract(`$column`, '$.\"$locale\"')) collate utf8mb4_unicode_ci like ?",
                            [$like],
                        );
                    }
                } else {
                    $query->orWhere($column, 'like', $like);
                }
            }

            if ($slug === '') {
                return;
            }
            $slugLike = '%'.addcslashes($slug, '%_\\').'%';
            foreach ($this->searchableSlugs ?? [] as $column) {
                if (in_array($column, $translatable, true)) {
                    foreach (config('app.supported_locales') as $locale) {
                        $query->orWhere("$column->$locale", 'like', $slugLike);
                    }
                } else {
                    $query->orWhere($column, 'like', $slugLike);
                }
            }
        });
    }
}
