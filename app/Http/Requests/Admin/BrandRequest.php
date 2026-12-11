<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Create/update a brand. Route authorization (can:catalog.manage) is done by middleware. */
class BrandRequest extends FormRequest
{
    /** The slug defaults to the name. Brand names and slugs are not translated; the description is. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug(filled($this->input('slug')) ? (string) $this->input('slug') : (string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
            'remove_logo' => $this->boolean('remove_logo'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('brands', 'slug')->ignore($this->route('brand'))],
            'description' => ['nullable', 'array'],
            'description.vi' => ['nullable', 'string', 'max:5000'],
            'description.en' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            // No SVG: it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'description.vi' => 'description (Vietnamese)',
            'description.en' => 'description (English)',
            'sort_order' => 'sort order',
        ];
    }

    /** Brand columns, with empty description translations dropped (they fall back to vi). */
    public function brandData(): array
    {
        return [
            'name' => $this->validated('name'),
            'slug' => $this->validated('slug'),
            'description' => array_filter((array) $this->validated('description', []), 'filled'),
            'is_active' => $this->validated('is_active'),
            'sort_order' => (int) $this->validated('sort_order', 0),
        ];
    }
}
