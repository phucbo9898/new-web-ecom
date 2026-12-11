<?php

namespace App\Http\Requests\Admin;

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create/update a spec (attribute) and, for select specs, its options in display order.
 * Route authorization (can:catalog.manage) is done by middleware.
 */
class AttributeRequest extends FormRequest
{
    public const MAX_VALUES = 200;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::lower(trim((string) $this->input('code'))),
            'is_filterable' => $this->boolean('is_filterable'),
            // Rows come from a dynamic table; reindex so errors point at the row's position.
            'values' => array_values(array_filter((array) $this->input('values', []), 'is_array')),
        ]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('attributes', 'code')->ignore($this->route('attribute'))],
            'name' => ['required', 'array'],
            'name.vi' => ['required', 'string', 'max:255'],
            'name.en' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::enum(AttributeType::class)],
            'unit' => ['nullable', 'string', 'max:20'],
            'is_filterable' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'values' => [Rule::requiredIf($this->input('type') === AttributeType::Select->value), 'array', 'max:'.self::MAX_VALUES],
            'values.*.id' => ['nullable', 'integer'],
            'values.*.value' => ['required', 'array'],
            'values.*.value.vi' => ['required', 'string', 'max:100'],
            'values.*.value.en' => ['nullable', 'string', 'max:100'],
            'values.*.color_hex' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The code must start with a letter and contain only lowercase letters, digits and underscores.',
            'values.required' => 'A select spec needs at least one option.',
            'values.*.color_hex.regex' => 'The color must be a hex code like #1f2937.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name.vi' => 'name (Vietnamese)',
            'name.en' => 'name (English)',
            'sort_order' => 'sort order',
            'values.*.value.vi' => 'option (Vietnamese)',
            'values.*.value.en' => 'option (English)',
            'values.*.color_hex' => 'color',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Attribute|null $attribute */
            $attribute = $this->route('attribute');
            $type = AttributeType::from($this->input('type'));
            $rows = $this->rows();

            if ($type === AttributeType::Text && $this->boolean('is_filterable')) {
                $validator->errors()->add('is_filterable', 'Text specs cannot be used as shop filters.');
            }

            // Options must be unique (case-insensitive, per language).
            foreach (['vi', 'en'] as $locale) {
                $seen = [];
                foreach ($rows as $i => $row) {
                    $value = mb_strtolower(trim((string) ($row['value'][$locale] ?? '')));
                    if ($value === '') {
                        continue;
                    }
                    if (isset($seen[$value])) {
                        $validator->errors()->add("values.$i.value.$locale", 'This option is listed twice.');
                    }
                    $seen[$value] = true;
                }
            }

            // Existing option ids must belong to this spec.
            $ids = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id);
            $ownIds = $attribute ? $attribute->values()->pluck('id') : collect();
            if ($ids->diff($ownIds)->isNotEmpty()) {
                $validator->errors()->add('values', 'One of the options does not belong to this spec.');
            }

            if (! $attribute) {
                return;
            }

            if ($attribute->type !== $type && $attribute->isInUse()) {
                $validator->errors()->add('type', 'The type cannot change while products use this spec.');

                return;
            }

            // Options in use (by product specs or variant options) cannot be removed.
            $kept = $type === AttributeType::Select ? $ids->all() : [];
            $removedInUse = array_diff($attribute->usedValueIds(), $kept);
            if ($removedInUse) {
                $names = AttributeValue::whereKey($removedInUse)->get()->map->getTranslation('value', 'vi')->implode(', ');
                $validator->errors()->add('values', "These options are used by products and cannot be removed: {$names}.");
            }
        }];
    }

    /** @return list<array{id?: mixed, value: array, color_hex?: ?string}> */
    public function rows(): array
    {
        return $this->input('values', []);
    }

    public function attributeData(): array
    {
        return [
            'code' => $this->validated('code'),
            'name' => array_filter($this->validated('name'), 'filled'),
            'type' => $this->validated('type'),
            'unit' => $this->validated('unit'),
            'is_filterable' => $this->validated('is_filterable'),
            'sort_order' => (int) $this->validated('sort_order', 0),
        ];
    }
}
