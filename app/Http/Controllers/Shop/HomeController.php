<?php

namespace App\Http\Controllers\Shop;

use App\Enums\ProductSort;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Illuminate\View\View;

class HomeController extends Controller
{
    private const PER_SECTION = 8;

    public function __invoke(): View
    {
        $products = fn () => Product::query()->visible()->withCardData()->take(self::PER_SECTION);
        $visibleCategories = Category::visibleIds();

        return view('shop.home', [
            'banners' => Banner::visible()->where('position', 'home_slider')->orderBy('sort_order')->with('media')->get(),
            'categories' => Category::query()->whereNull('parent_id')->whereIn('id', $visibleCategories)
                ->with('media')->orderBy('sort_order')->get(),
            // [heading, products, sort order of the "View all" link]
            'sections' => [
                [__('Featured products'), $products()->where('is_featured', true)->latest()->latest('id')->get(), ProductSort::Featured],
                [__('New arrivals'), $products()->latest()->latest('id')->get(), ProductSort::Newest],
                [__('Best sellers'), $products()->orderByDesc('sold_count')->latest('id')->get(), ProductSort::BestSelling],
            ],
        ]);
    }
}
