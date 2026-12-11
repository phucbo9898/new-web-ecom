<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    /** Tree of all categories; a flat list of matches (with their parent path) while searching or filtering. */
    public function index(Request $request): View
    {
        $search = Str::limit(trim($request->string('q')), 100, '');
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;
        $filtering = $search !== '' || $status !== null;
        $counts = ['products', 'specs', 'children'];

        if (! $filtering) {
            $categories = Category::tree(with: ['media'], withCount: $counts);
        } else {
            $all = Category::get(['id', 'parent_id', 'name']);
            $names = $all->mapWithKeys(fn (Category $c) => [$c->id => $c->getTranslation('name', 'vi')]);
            $parents = $all->pluck('parent_id', 'id');

            $categories = Category::query()
                ->with('media')->withCount($counts)
                ->search($search)
                ->when($status, fn ($query) => $query->where('is_active', $status === 'active'))
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->each(function (Category $category) use ($names, $parents) {
                    $path = [];
                    for ($id = $parents[$category->id] ?? null; $id; $id = $parents[$id] ?? null) {
                        array_unshift($path, $names[$id]);
                    }
                    $category->depth = 0;
                    $category->path = $path;
                })
                ->all();
        }

        return view('admin.categories.index', [
            'categories' => $categories,
            'filtering' => $filtering,
            'total' => $filtering ? Category::count() : count($categories),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Category(['is_active' => true]));
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $category = DB::transaction(fn () => $this->save(new Category, $request));

        return redirect()->route('admin.categories.index')
            ->with('success', "Đã tạo danh mục “{$category->getTranslation('name', 'vi')}”.");
    }

    public function edit(Category $category): View
    {
        return $this->form($category->load(['specs', 'media']));
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        DB::transaction(fn () => $this->save($category, $request));

        return redirect()->route('admin.categories.index')
            ->with('success', "Đã cập nhật danh mục “{$category->getTranslation('name', 'vi')}”.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        $name = $category->getTranslation('name', 'vi');

        if ($category->children()->exists()) {
            return back()->with('error', "Không thể xoá “{$name}” vì còn danh mục con.");
        }

        // Products keep a FK to their category even when soft-deleted.
        if (Product::withTrashed()->where('category_id', $category->id)->exists()) {
            return back()->with('error', "Không thể xoá “{$name}” vì còn sản phẩm thuộc danh mục này.");
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', "Đã xoá danh mục “{$name}”.");
    }

    private function form(Category $category): View
    {
        $except = $category->exists ? [$category->id] : [];

        return view('admin.categories.form', [
            'category' => $category,
            'parents' => Category::tree(except: $except),
            'attributes' => Attribute::orderBy('sort_order')->get(),
        ]);
    }

    private function save(Category $category, CategoryRequest $request): Category
    {
        $category->fill($request->categoryData())->save();
        $category->specs()->sync($request->specs());

        if ($request->validated('remove_image')) {
            $category->clearMediaCollection('image');
        }
        if ($request->hasFile('image')) {
            $category->addMediaFromRequest('image')->toMediaCollection('image');
        }

        return $category;
    }
}
