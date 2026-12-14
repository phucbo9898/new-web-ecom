<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\ProductListingService;
use App\Support\ProductFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** All products and the keyword search results (same listing page, filters and sort). */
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
}
