<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ProductDetailService;
use App\Services\ProductListingService;
use App\Support\ProductFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** All products, the keyword search results (same listing page, filters and sort) and the product page. */
class ProductController extends Controller
{
    public function __construct(private ProductListingService $listing) {}

    public function index(Request $request): View
    {
        $filters = ProductFilters::fromArray($request->query());

        return view('shop.products.index', [
            ...$this->listing->listing($filters),
            'filters' => $filters,
            'title' => $filters->q === '' ? __('All products') : __('Search results for “:q”', ['q' => $filters->q]),
            'formAction' => route('products.index'),
            'category' => null,
            'breadcrumbs' => [],
            'noindex' => $filters->q !== '' || $filters->hasFilters(),
        ]);
    }

    public function search(Request $request): View|RedirectResponse
    {
        $filters = ProductFilters::fromArray($request->query());

        // Nothing to search for: show every product, keeping any filters.
        if ($filters->q === '') {
            return redirect()->route('products.index', $filters->query());
        }

        return view('shop.products.index', [
            ...$this->listing->listing($filters),
            'filters' => $filters,
            'title' => __('Search results for “:q”', ['q' => $filters->q]),
            'formAction' => route('search'),
            'category' => null,
            'breadcrumbs' => [],
            'noindex' => true,
        ]);
    }

    public function show(Request $request, string $slug, ProductDetailService $detail): View|RedirectResponse
    {
        $product = Product::query()->visible()->whereSlug($slug)->first()
            ?? Product::query()->visible()->where(function (Builder $query) use ($slug) {
                foreach (config('app.supported_locales') as $locale) {
                    $query->orWhere("slug->$locale", $slug);
                }
            })->first();

        abort_if($product === null, 404);

        // A slug of the other language (e.g. a shared link after switching): send to this language's URL.
        if ($product->slug !== $slug) {
            $query = $request->getQueryString();

            return redirect()->to(route('products.show', $product->slug).($query ? '?'.$query : ''), 301);
        }

        $variant = $request->query('variant');

        return view('shop.products.show', [
            ...$detail->detail($product, $variant),
            'alternateUrls' => collect(config('app.supported_locales'))
                ->mapWithKeys(fn (string $locale) => [$locale => localized_route('products.show', $locale, [
                    'slug' => $product->getTranslation('slug', $locale),
                ])])
                ->all(),
        ]);
    }
}
