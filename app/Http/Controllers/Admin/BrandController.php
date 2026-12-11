<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BrandRequest;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BrandController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $search = Str::limit(trim($request->string('q')), 100, '');
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $brands = Brand::query()
            ->with('media')
            ->withCount('products')
            ->search($search)
            ->when($status, fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderBy('sort_order')->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.brands.index', [
            'brands' => $brands,
            'filtering' => $search !== '' || $status !== null,
            'total' => Brand::count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.brands.form', ['brand' => new Brand(['is_active' => true])]);
    }

    public function store(BrandRequest $request): RedirectResponse
    {
        $brand = DB::transaction(fn () => $this->save(new Brand, $request));

        return redirect()->route('admin.brands.index')->with('success', "Brand “{$brand->name}” created.");
    }

    public function edit(Brand $brand): View
    {
        return view('admin.brands.form', ['brand' => $brand->load('media')]);
    }

    public function update(BrandRequest $request, Brand $brand): RedirectResponse
    {
        DB::transaction(fn () => $this->save($brand, $request));

        return redirect()->route('admin.brands.index')->with('success', "Brand “{$brand->name}” updated.");
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        // Deleting would silently clear brand_id on its products (including soft-deleted ones).
        if (Product::withTrashed()->where('brand_id', $brand->id)->exists()) {
            return back()->with('error', "Cannot delete “{$brand->name}”: it still has products.");
        }

        $brand->delete();

        return redirect()->route('admin.brands.index')->with('success', "Brand “{$brand->name}” deleted.");
    }

    private function save(Brand $brand, BrandRequest $request): Brand
    {
        $brand->fill($request->brandData())->save();

        if ($request->validated('remove_logo')) {
            $brand->clearMediaCollection('logo');
        }
        if ($request->hasFile('logo')) {
            $brand->addMediaFromRequest('logo')->toMediaCollection('logo');
        }

        return $brand;
    }
}
