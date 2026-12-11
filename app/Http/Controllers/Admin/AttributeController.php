<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttributeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttributeRequest;
use App\Models\Attribute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Spec definitions (attributes) and their options. */
class AttributeController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $search = Str::limit(trim($request->string('q')), 100, '');
        $type = AttributeType::tryFrom((string) $request->query('type'));
        $filterable = in_array($request->query('filterable'), ['yes', 'no'], true) ? $request->query('filterable') : null;

        $attributes = Attribute::query()
            ->with('values')
            ->withCount(['categories', 'values'])
            ->search($search)
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($filterable, fn ($query) => $query->where('is_filterable', $filterable === 'yes'))
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.attributes.index', [
            'specs' => $attributes,
            'productCounts' => Attribute::productCounts($attributes->pluck('id')),
            'filtering' => $search !== '' || $type || $filterable,
            'total' => Attribute::count(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Attribute(['type' => AttributeType::Select]));
    }

    public function store(AttributeRequest $request): RedirectResponse
    {
        $attribute = DB::transaction(fn () => $this->save(new Attribute, $request));

        return redirect()->route('admin.attributes.index')
            ->with('success', "Spec “{$attribute->getTranslation('name', 'vi')}” created.");
    }

    public function edit(Attribute $attribute): View
    {
        return $this->form($attribute->load(['values', 'categories']));
    }

    public function update(AttributeRequest $request, Attribute $attribute): RedirectResponse
    {
        DB::transaction(fn () => $this->save($attribute, $request));

        return redirect()->route('admin.attributes.index')
            ->with('success', "Spec “{$attribute->getTranslation('name', 'vi')}” updated.");
    }

    public function destroy(Attribute $attribute): RedirectResponse
    {
        $name = $attribute->getTranslation('name', 'vi');

        if ($attribute->isInUse()) {
            return back()->with('error', "Cannot delete “{$name}”: products still use it.");
        }

        // Cascades to its options and removes it from categories.
        $attribute->delete();

        return redirect()->route('admin.attributes.index')->with('success', "Spec “{$name}” deleted.");
    }

    private function form(Attribute $attribute): View
    {
        return view('admin.attributes.form', [
            'attribute' => $attribute,
            'usedValueIds' => $attribute->exists ? $attribute->usedValueIds() : [],
            'inUse' => $attribute->exists && $attribute->isInUse(),
        ]);
    }

    private function save(Attribute $attribute, AttributeRequest $request): Attribute
    {
        $attribute->fill($request->attributeData())->save();

        $rows = $attribute->type === AttributeType::Select ? $request->rows() : [];
        $keep = [];

        foreach ($rows as $position => $row) {
            $data = [
                'value' => array_filter($row['value'], 'filled'),
                'color_hex' => filled($row['color_hex'] ?? null) ? Str::lower($row['color_hex']) : null,
                'sort_order' => $position,
            ];

            $value = filled($row['id'] ?? null)
                ? tap($attribute->values()->findOrFail($row['id']))->update($data)
                : $attribute->values()->create($data);

            $keep[] = $value->id;
        }

        // Removed options; the request already refused to remove options in use.
        $attribute->values()->whereNotIn('id', $keep)->delete();

        return $attribute;
    }
}
