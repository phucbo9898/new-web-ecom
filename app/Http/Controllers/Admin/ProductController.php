<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProductController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private ProductService $products) {}

    public function index(Request $request): View
    {
        $search = Str::limit(trim($request->string('q')), 100, '');
        $status = (string) $request->query('status');
        $trashed = $status === 'trashed';
        $status = ProductStatus::tryFrom($status);
        $category = Category::find($request->integer('category') ?: null);
        $brand = Brand::find($request->integer('brand') ?: null);
        $outOfStock = $request->query('stock') === 'out';

        $products = Product::query()
            ->when($trashed, fn (Builder $query) => $query->onlyTrashed())
            ->with(['media', 'category', 'brand'])
            ->withCount('variants')
            ->withMin('variants', 'price')
            ->withMax('variants', 'price')
            ->withSum('variants', 'stock')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->search($search)
                ->orWhereHas('variants', fn (Builder $variants) => $variants->where('sku', 'like', '%'.addcslashes($search, '%_\\').'%'))))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($category, fn (Builder $query) => $query->whereIn('category_id', [$category->id, ...$category->descendantIds()]))
            ->when($brand, fn (Builder $query) => $query->where('brand_id', $brand->id))
            ->when($outOfStock, fn (Builder $query) => $query->whereDoesntHave('variants', fn (Builder $variants) => $variants->where('is_active', true)->where('stock', '>', 0)))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'trashed' => $trashed,
            'filtering' => $search !== '' || $status || $trashed || $category || $brand || $outOfStock,
            'total' => Product::count(),
            'categories' => Category::tree(),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Product([
            'status' => ProductStatus::Draft,
            'track_serial' => true,
            'warranty_months' => 12,
        ]));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = $this->products->save(new Product, $request);

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "Product “{$product->getTranslation('name', 'vi')}” created.");
    }

    public function edit(Product $product): View
    {
        return $this->form($product->load(['variants.options', 'attributeValues', 'media']));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $this->products->save($product, $request);

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "Product “{$product->getTranslation('name', 'vi')}” updated.");
    }

    /** Soft delete: variants, IMEIs and order history stay; the product can be restored from the trash. */
    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return redirect()->route('admin.products.index')
            ->with('success', "Product “{$product->getTranslation('name', 'vi')}” moved to the trash.");
    }

    public function restore(int $product): RedirectResponse
    {
        $product = Product::onlyTrashed()->findOrFail($product);
        $product->restore();

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "Product “{$product->getTranslation('name', 'vi')}” restored.");
    }

    private function form(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::tree(),
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'state' => $this->formState($product),
        ]);
    }

    /**
     * Initial state of the Alpine form: spec definitions per category, current spec values,
     * variant rows and images (old input wins after a failed submit).
     */
    private function formState(Product $product): array
    {
        $categories = Category::with('specs.values')->get();
        $specDefinitions = $categories->flatMap->specs->unique('id')->mapWithKeys(fn ($spec) => [$spec->id => [
            'id' => $spec->id,
            'name' => $spec->getTranslation('name', 'vi'),
            'type' => $spec->type->value,
            'unit' => $spec->unit,
            'values' => $spec->values->map(fn ($value) => [
                'id' => $value->id,
                'label' => $value->getTranslation('value', 'vi'),
                'color' => $value->color_hex,
            ])->all(),
        ]]);
        $categorySpecs = $categories->mapWithKeys(fn (Category $category) => [$category->id => $category->specs->map(fn ($spec) => [
            'id' => $spec->id,
            'required' => (bool) $spec->pivot->is_required,
        ])->all()]);

        $specValues = $product->exists
            ? $product->attributeValues->mapWithKeys(fn ($row) => [$row->attribute_id => [
                'value_id' => $row->attribute_value_id,
                'text' => ['vi' => $row->getTranslation('value', 'vi', false), 'en' => $row->getTranslation('value', 'en', false)],
            ]])->all()
            : [];

        $variants = $product->exists ? $product->variants : collect();
        $axes = $variants->flatMap->options->pluck('attribute_id')->unique()->values()->all();
        $locked = $product->exists ? $this->lockedVariantIds($variants->pluck('id')->all()) : [];

        $money = fn (?int $amount) => $amount === null ? null : number_format($amount, 0, ',', '.');
        $rows = $variants->map(fn (ProductVariant $variant) => [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'price' => $money($variant->price),
            'compare_at_price' => $money($variant->compare_at_price),
            'cost_price' => $money($variant->cost_price),
            'stock' => $variant->stock,
            'is_active' => $variant->is_active,
            'options' => $variant->options->mapWithKeys(fn ($value) => [$value->attribute_id => $value->id])->all(),
        ])->values()->all();
        $default = max(0, (int) $variants->values()->search(fn ($variant) => $variant->is_default));

        if (session()->hasOldInput()) {
            $specValues = (array) old('specs', []);
            $axes = array_map('intval', (array) old('axes', []));
            $rows = array_values((array) old('variants', []));
            $default = (int) old('default_variant', 0);
        }

        if (! $rows) {
            $rows = [['id' => null, 'sku' => '', 'price' => null, 'compare_at_price' => null, 'cost_price' => null, 'stock' => 0, 'is_active' => true, 'options' => []]];
        }

        return [
            'categoryId' => (int) old('category_id', $product->category_id),
            'trackSerial' => (bool) old('track_serial', $product->track_serial),
            'specDefinitions' => $specDefinitions,
            'categorySpecs' => $categorySpecs,
            'specValues' => (object) $specValues,
            'axes' => $axes,
            'variants' => collect($rows)->map(fn ($row, $i) => [
                'key' => 'v'.$i,
                'id' => $row['id'] ?? null,
                'sku' => $row['sku'] ?? '',
                'price' => $row['price'] ?? null,
                'compare_at_price' => $row['compare_at_price'] ?? null,
                'cost_price' => $row['cost_price'] ?? null,
                'stock' => $row['stock'] ?? 0,
                'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options' => (object) ($row['options'] ?? []),
                'locked' => in_array((int) ($row['id'] ?? 0), $locked, true),
            ])->all(),
            'defaultVariant' => $default,
            'images' => $product->exists ? $product->getMedia('images')->map(fn (Media $media) => [
                'id' => $media->id,
                'url' => $media->getUrl('thumb'),
                'removed' => in_array($media->id, array_map('intval', (array) old('remove_images', [])), true),
            ])->values()->all() : [],
            'errors' => (object) (session('errors')?->getBag('default')->toArray() ?? []),
            'specTypes' => array_column(AttributeType::cases(), 'value'),
        ];
    }

    /** Variants that have IMEIs or orders: they can be deactivated but not removed. */
    private function lockedVariantIds(array $ids): array
    {
        return DB::table('product_serials')->whereIn('product_variant_id', $ids)->pluck('product_variant_id')
            ->merge(DB::table('order_items')->whereIn('product_variant_id', $ids)->pluck('product_variant_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
