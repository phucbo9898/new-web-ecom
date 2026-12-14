<?php

namespace App\Http\Controllers\Shop;

use App\Enums\CompareResult;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CompareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The comparison page and the list behind it. Changes answer JSON to the Alpine store (fetch with
 * Accept: application/json) and redirect back with a flash message to plain form posts.
 */
class CompareController extends Controller
{
    public function __construct(private CompareService $compare) {}

    public function index(): View
    {
        $products = $this->compare->products();

        return view('shop.compare', [
            'products' => $products,
            'rows' => $this->compare->rows($products),
            'category' => $products->first()?->category,
        ]);
    }

    /** Products the "add a product" picker offers (?q= filters them like the shop search). */
    public function suggestions(Request $request): JsonResponse
    {
        return response()->json($this->compare->suggestions($request->query('q')));
    }

    public function store(Request $request, int $product): JsonResponse|RedirectResponse
    {
        $model = Product::query()->visible()->findOrFail($product);
        $result = $this->compare->add($model, $request->boolean('replace'));

        return $this->respond($request, $result->message(), $result->ok(), $result);
    }

    public function destroy(Request $request, int $product): JsonResponse|RedirectResponse
    {
        $this->compare->remove($product);

        return $this->respond($request, __('Removed from the comparison.'));
    }

    public function clear(Request $request): JsonResponse|RedirectResponse
    {
        $this->compare->clear();

        return $this->respond($request, __('The comparison list was cleared.'));
    }

    private function respond(Request $request, string $message, bool $ok = true, ?CompareResult $result = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'result' => $result?->value,
                'message' => $message,
                'items' => $this->compare->summary(),
            ], $ok ? 200 : 422);
        }

        return back(fallback: route('compare.index'))->with('compare_message', ['ok' => $ok, 'text' => $message]);
    }
}
