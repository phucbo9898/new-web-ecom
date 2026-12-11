<?php

namespace App\Http\Requests\Admin;

use App\Models\Attribute;
use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create/update a category. Route authorization (can:catalog.manage) is done by middleware. */
class CategoryRequest extends FormRequest
{
    /** Translated text fields: field => max length. */
    public const TRANSLATED = [
        'name' => 255,
        'description' => 5000,
        'meta_title' => 255,
        'meta_description' => 500,
    ];

    /**
     * Slugs default to the name; the English slug falls back to the Vietnamese name,
     * so every category is reachable under /en even before it is translated.
     */
    protected function prepareForValidation(): void
    {
        $name = (array) $this->input('name', []);
        $slug = (array) $this->input('slug', []);
        $nameVi = (string) ($name['vi'] ?? '');

        $this->merge([
            'slug' => [
                'vi' => Str::slug(filled($slug['vi'] ?? null) ? $slug['vi'] : $nameVi),
                'en' => Str::slug(filled($slug['en'] ?? null) ? $slug['en'] : (filled($name['en'] ?? null) ? $name['en'] : $nameVi)),
            ],
            'is_active' => $this->boolean('is_active'),
            'remove_image' => $this->boolean('remove_image'),
        ]);
    }

    public function rules(): array
    {
        $category = $this->route('category');

        $rules = [];
        foreach (self::TRANSLATED as $field => $max) {
            $rules[$field] = ['nullable', 'array'];
            $rules["$field.vi"] = [$field === 'name' ? 'required' : 'nullable', 'string', "max:$max"];
            $rules["$field.en"] = ['nullable', 'string', "max:$max"];
        }

        foreach (['vi', 'en'] as $locale) {
            $rules["slug.$locale"] = ['required', 'string', 'max:255',
                Rule::unique('categories', "slug->$locale")->ignore($category)];
        }

        return $rules + [
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'icon' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['boolean'],
            'specs' => ['nullable', 'array'],
            'specs.*.enabled' => ['nullable', 'boolean'],
            'specs.*.is_required' => ['nullable', 'boolean'],
            'specs.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Category|null $category */
                $category = $this->route('category');
                $parentId = $this->integer('parent_id') ?: null;

                if ($category && $parentId
                    && ($parentId === $category->id || in_array($parentId, $category->descendantIds(), true))) {
                    $validator->errors()->add('parent_id', 'The parent cannot be this category or one of its subcategories.');
                }

                $ids = array_keys($this->specs());
                if ($ids && Attribute::whereKey($ids)->count() !== count($ids)) {
                    $validator->errors()->add('specs', 'One of the selected specs does not exist.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'name.vi' => 'name (Vietnamese)',
            'name.en' => 'name (English)',
            'slug.vi' => 'slug (Vietnamese)',
            'slug.en' => 'slug (English)',
            'description.vi' => 'description (Vietnamese)',
            'description.en' => 'description (English)',
            'meta_title.vi' => 'meta title (Vietnamese)',
            'meta_title.en' => 'meta title (English)',
            'meta_description.vi' => 'meta description (Vietnamese)',
            'meta_description.en' => 'meta description (English)',
            'parent_id' => 'parent category',
            'icon' => 'icon',
            'sort_order' => 'sort order',
            'image' => 'image',
        ];
    }

    /** Category columns, with empty translations dropped (they fall back to vi). */
    public function categoryData(): array
    {
        $data = [];
        foreach (array_keys(self::TRANSLATED) as $field) {
            $data[$field] = array_filter((array) $this->validated($field, []), 'filled');
        }

        return $data + [
            'slug' => $this->validated('slug'),
            'parent_id' => $this->validated('parent_id'),
            'icon' => $this->validated('icon'),
            'is_active' => $this->validated('is_active'),
            'sort_order' => (int) $this->validated('sort_order', 0),
        ];
    }

    /**
     * Checked specs as pivot rows: attribute_id => [is_required, sort_order].
     *
     * @return array<int, array{is_required: bool, sort_order: int}>
     */
    public function specs(): array
    {
        return collect((array) $this->input('specs', []))
            ->filter(fn ($spec) => is_array($spec) && filter_var($spec['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->mapWithKeys(fn ($spec, $id) => [(int) $id => [
                'is_required' => filter_var($spec['is_required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'sort_order' => (int) ($spec['sort_order'] ?? 0),
            ]])
            ->all();
    }
}
