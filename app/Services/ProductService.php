<?php

namespace App\Services;

use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Saves a product with its specs, variants and images from the admin form. */
class ProductService
{
    public function __construct(private InventoryService $inventory) {}

    public function save(Product $product, ProductRequest $request): Product
    {
        return DB::transaction(function () use ($product, $request) {
            $product->fill($request->productData())->save();

            $this->saveSpecs($product, $request->specRows());
            $this->saveVariants($product, $request->variantRows());
            $this->saveImages($product, $request);

            return $product;
        });
    }

    /** Spec rows are replaced: nothing else refers to product_attribute_values by id. */
    private function saveSpecs(Product $product, array $rows): void
    {
        $product->attributeValues()->delete();

        foreach ($rows as $row) {
            $product->attributeValues()->create($row);
        }
    }

    private function saveVariants(Product $product, array $rows): void
    {
        // Removed variants go first so their SKUs can be reused by new rows (the request refused locked ones).
        $keep = array_filter(array_column($rows, 'id'));
        $product->variants()->whereNotIn('id', $keep)->delete();

        foreach ($rows as $position => $row) {
            $data = [
                'sku' => $row['sku'],
                'price' => $row['price'],
                'compare_at_price' => $row['compare_at_price'],
                'cost_price' => $row['cost_price'],
                'is_active' => $row['is_active'],
                'is_default' => $row['is_default'],
                'sort_order' => $position,
            ];

            /** @var ProductVariant $variant */
            $variant = $row['id']
                ? tap($product->variants()->findOrFail($row['id']))->fill($data)
                : $product->variants()->make($data);

            if (! $product->track_serial) {
                $variant->stock = $row['stock'];
            }
            $variant->save();

            if ($product->track_serial) {
                $this->inventory->syncStock($variant);
            }

            $variant->options()->sync($row['options']);
        }
    }

    private function saveImages(Product $product, ProductRequest $request): void
    {
        $remove = array_map('intval', $request->validated('remove_images', []));
        $product->getMedia('images')->whereIn('id', $remove)->each(fn (Media $media) => $media->delete());

        foreach ($request->file('images', []) as $file) {
            $product->addMedia($file)->toMediaCollection('images');
        }

        // Requested order first, then anything not mentioned (e.g. new uploads) in upload order.
        $order = array_map('intval', $request->validated('image_order', []));
        $ids = $product->refresh()->getMedia('images')->pluck('id');
        Media::setNewOrder($ids->sortBy(fn ($id) => [in_array($id, $order, true) ? array_search($id, $order, true) : PHP_INT_MAX, $id])->values()->all());
    }
}
