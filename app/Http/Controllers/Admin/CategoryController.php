<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::tree(with: ['media'], withCount: ['products', 'specs', 'children']),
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
