<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ProductListingService;
use App\Support\ProductFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A category's products (subcategories included), with the category's spec filters. */
class CategoryController extends Controller
{
    public function __construct(private ProductListingService $listing) {}

    public function show(Request $request, string $slug): View|RedirectResponse
    {
        $category = Category::whereSlug($slug)->first()
            ?? Category::query()->where(function (Builder $query) use ($slug) {
                foreach (config('app.supported_locales') as $locale) {
                    $query->orWhere("slug->$locale", $slug);
                }
            })->first();

        abort_unless($category?->isVisible(), 404);

        // A slug of the other language (e.g. a shared link after switching): send to this language's URL.
        if ($category->slug !== $slug) {
            $query = $request->getQueryString();

            return redirect()->to(route('categories.show', $category->slug).($query ? '?'.$query : ''), 301);
        }

        $filters = ProductFilters::fromArray($request->query());

        return view('shop.products.index', [
            ...$this->listing->listing($filters, $category),
            'filters' => $filters,
            'title' => $category->name,
            'metaTitle' => $category->meta_title ?: $category->name,
            'metaDescription' => $category->meta_description,
            'formAction' => route('categories.show', $category->slug),
            'category' => $category,
            'breadcrumbs' => $this->ancestors($category),
            'alternateUrls' => $this->alternateUrls($category, $filters),
            'noindex' => $filters->q !== '' || $filters->hasFilters(),
        ]);
    }

    /** @return list<Category> parents from the top down */
    private function ancestors(Category $category): array
    {
        $ancestors = [];
        $parentId = $category->parent_id;
        while ($parentId && count($ancestors) < 10) {
            $parent = Category::find($parentId);
            if (! $parent) {
                break;
            }
            array_unshift($ancestors, $parent);
            $parentId = $parent->parent_id;
        }

        return $ancestors;
    }

    /** @return array<string, string> the same listing in each language, with that language's slug */
    private function alternateUrls(Category $category, ProductFilters $filters): array
    {
        $query = http_build_query($filters->query());

        return collect(config('app.supported_locales'))
            ->mapWithKeys(fn (string $locale) => [$locale => localized_route('categories.show', $locale, [
                'slug' => $category->getTranslation('slug', $locale),
            ]).($query ? '?'.$query : '')])
            ->all();
    }
}
