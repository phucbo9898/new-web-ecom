<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SerialStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SerialStoreRequest;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** IMEIs/serials of a serial-tracked product (permission: inventory.manage). */
class SerialController extends Controller
{
    public const PER_PAGE = 50;

    public function __construct(private InventoryService $inventory) {}

    public function index(Request $request, Product $product): View
    {
        abort_unless($product->track_serial, 404);

        $product->load(['variants.options']);
        $variantIds = $product->variants->pluck('id');
        $search = Str::upper(Str::limit(trim($request->string('q')), 50, ''));
        $status = SerialStatus::tryFrom((string) $request->query('status'));
        $variant = $product->variants->firstWhere('id', $request->integer('variant'));

        $serials = ProductSerial::query()
            ->whereIn('product_variant_id', $variant ? [$variant->id] : $variantIds)
            ->when($search !== '', fn (Builder $query) => $query->where('serial_number', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = ProductSerial::whereIn('product_variant_id', $variantIds)
            ->selectRaw('product_variant_id, status, count(*) as total')
            ->groupBy('product_variant_id', 'status')
            ->get()
            ->groupBy('product_variant_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->status->value => (int) $row->total]));

        return view('admin.serials.index', [
            'product' => $product,
            'serials' => $serials,
            'counts' => $counts,
            'variantLabels' => $product->variants->mapWithKeys(fn (ProductVariant $v) => [$v->id => $this->variantLabel($v)]),
            'variantOptions' => $product->variants->mapWithKeys(fn (ProductVariant $v) => [$v->id => $v->options->sortBy(fn ($value) => $value->attribute->sort_order)->map->getTranslation('value', 'vi')->implode(' / ')]),
            'filtering' => $search !== '' || $status || $variant,
        ]);
    }

    public function store(SerialStoreRequest $request, Product $product): RedirectResponse
    {
        abort_unless($product->track_serial, 404);

        $variant = $product->variants()->findOrFail($request->validated('variant_id'));
        $numbers = $request->numbers();
        $this->inventory->addSerials($variant, $numbers);

        return redirect()->route('admin.products.serials.index', $product)
            ->with('success', count($numbers).(count($numbers) === 1 ? ' IMEI' : ' IMEIs')." added to {$variant->sku}.");
    }

    public function update(Request $request, ProductSerial $serial): RedirectResponse
    {
        $product = $this->productOf($serial);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (SerialStatus $s) => $s->value, InventoryService::MANUAL_STATUSES))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $this->inventory->canEdit($serial)) {
            return back()->with('error', "{$serial->serial_number} is {$serial->status->label()} and cannot be changed here.");
        }

        $this->inventory->changeStatus($serial, SerialStatus::from($data['status']), $data['note'] ?? null);

        return redirect()->route('admin.products.serials.index', $product)
            ->with('success', "{$serial->serial_number} marked as {$serial->status->label()}.");
    }

    public function destroy(ProductSerial $serial): RedirectResponse
    {
        $product = $this->productOf($serial);

        if (! $this->inventory->canRemove($serial)) {
            return back()->with('error', "{$serial->serial_number} is {$serial->status->label()} or linked to an order and cannot be deleted.");
        }

        $this->inventory->removeSerial($serial);

        return redirect()->route('admin.products.serials.index', $product)
            ->with('success', "{$serial->serial_number} deleted.");
    }

    /** The serial's product; 404 when it is trashed or no longer tracks serials. */
    private function productOf(ProductSerial $serial): Product
    {
        $product = Product::whereHas('variants', fn (Builder $query) => $query->whereKey($serial->product_variant_id))->first();
        abort_unless($product?->track_serial, 404);

        return $product;
    }

    private function variantLabel(ProductVariant $variant): string
    {
        $options = $variant->options->sortBy(fn ($value) => $value->attribute->sort_order)
            ->map->getTranslation('value', 'vi')->implode(' / ');

        return $options ? "{$options} · {$variant->sku}" : $variant->sku;
    }
}
