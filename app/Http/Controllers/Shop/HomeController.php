<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $productQuery = fn () => Product::active()->with(['brand', 'defaultVariant', 'media']);

        return view('shop.home', [
            'banners' => Banner::visible()->where('position', 'home_slider')->orderBy('sort_order')->get(),
            'categories' => Category::active()->whereNull('parent_id')->orderBy('sort_order')->get(),
            'featured' => $productQuery()->where('is_featured', true)->latest()->take(8)->get(),
            'bestSellers' => $productQuery()->orderByDesc('sold_count')->take(8)->get(),
        ]);
    }
}
