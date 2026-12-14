<?php

use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\ProductListingService;

beforeEach(function () {
    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->headphones = Category::factory()->create(['name' => ['vi' => 'Tai nghe', 'en' => 'Headphones'], 'slug' => ['vi' => 'tai-nghe', 'en' => 'headphones']]);
    $this->apple = Brand::factory()->create(['name' => 'Apple', 'slug' => 'apple']);
    $this->sony = Brand::factory()->create(['name' => 'Sony', 'slug' => 'sony']);
});

function review(Product $product, int $rating, ReviewStatus $status = ReviewStatus::Approved): void
{
    Review::create(['user_id' => User::factory()->create()->id, 'product_id' => $product->id, 'rating' => $rating, 'status' => $status]);
}

describe('all products', function () {
    it('lists only the products the shop shows', function () {
        shopProduct(['name' => 'Visible', 'category_id' => $this->phones->id]);
        shopProduct(['name' => 'Draft', 'category_id' => $this->phones->id, 'status' => ProductStatus::Draft]);
        shopProduct(['name' => 'Deleted', 'category_id' => $this->phones->id])->delete();
        shopProduct(['name' => 'In Hidden', 'category_id' => Category::factory()->create(['is_active' => false])->id]);
        shopProduct(['name' => 'Not For Sale', 'category_id' => $this->phones->id])->variants()->update(['is_active' => false]);

        $response = $this->get('/products')->assertOk()->assertSee('Tất cả sản phẩm');

        expect(listedNames($response))->toBe(['Visible']);
    });

    it('hides products of a subcategory whose parent is hidden', function () {
        $hiddenParent = Category::factory()->create(['is_active' => false]);
        $child = Category::factory()->create(['parent_id' => $hiddenParent->id]);
        shopProduct(['name' => 'Orphan', 'category_id' => $child->id]);

        expect(listedNames($this->get('/products')))->toBe([]);
    });

    it('is served in English under /en with English names', function () {
        shopProduct(['name' => ['vi' => 'Điện thoại A', 'en' => 'Phone A'], 'slug' => ['vi' => 'dien-thoai-a', 'en' => 'phone-a'], 'category_id' => $this->phones->id]);

        $this->get('/en/products')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('All products')
            ->assertSee('Phone A')
            ->assertDontSee('Điện thoại A');
    });

    it('shows the cheapest active variant price with "from" when there are several', function () {
        $product = shopProduct(['name' => 'Multi', 'category_id' => $this->phones->id], price: 20_000_000);
        $product->variants()->create(['sku' => 'CHEAP-1', 'price' => 15_000_000, 'stock' => 1]);
        $product->variants()->create(['sku' => 'OFF-1', 'price' => 1_000_000, 'stock' => 1, 'is_active' => false]);

        $this->get('/products')->assertSeeInOrder(['Từ', '15.000.000 ₫'])->assertDontSee('1.000.000 ₫');
    });

    it('paginates 12 products per page and keeps the query string in page links', function () {
        foreach (range(1, 13) as $i) {
            shopProduct(['name' => "Phone $i", 'category_id' => $this->phones->id, 'brand_id' => $this->apple->id]);
        }

        $first = $this->get('/products?brand[]=apple');
        expect(listedNames($first))->toHaveCount(ProductListingService::PER_PAGE);
        $first->assertSee('13 sản phẩm')->assertSee('brand%5B0%5D=apple&amp;page=2', false);

        expect(listedNames($this->get('/products?brand[]=apple&page=2')))->toHaveCount(1);
    });

    it('shows an empty state for a page past the last one', function () {
        shopProduct(['category_id' => $this->phones->id]);

        $this->get('/products?page=99')->assertOk()->assertSee('Không tìm thấy sản phẩm nào');
    });

    it('can be viewed by guests and signed-in customers', function () {
        $this->get('/products')->assertOk();
        $this->actingAs(User::factory()->create())->get('/products')->assertOk();
    });
});

describe('search', function () {
    beforeEach(function () {
        shopProduct(['name' => ['vi' => 'Điện thoại iPhone 16', 'en' => 'iPhone 16 smartphone'], 'slug' => ['vi' => 'dien-thoai-iphone-16', 'en' => 'iphone-16-smartphone'], 'category_id' => $this->phones->id, 'brand_id' => $this->apple->id]);
        shopProduct(['name' => 'WH-1000XM5', 'category_id' => $this->headphones->id, 'brand_id' => $this->sony->id]);
    });

    it('finds products by name in either language, ignoring case', function () {
        expect(listedNames($this->get('/search?q=IPHONE')))->toBe(['Điện thoại iPhone 16'])
            ->and(listedNames($this->get('/search?q=Smartphone')))->toBe(['Điện thoại iPhone 16']);
    });

    it('finds products typed without Vietnamese accents', function () {
        expect(listedNames($this->get('/search?q=dien thoai')))->toBe(['Điện thoại iPhone 16'])
            ->and(listedNames($this->get('/search?q=tai nghe')))->toBe(['WH-1000XM5']);
    });

    it('finds products by brand and by category name', function () {
        expect(listedNames($this->get('/search?q=sony')))->toBe(['WH-1000XM5'])
            ->and(listedNames($this->get('/en/search?q=headphones')))->toBe(['WH-1000XM5']);
    });

    it('requires every word to match, in any field', function () {
        expect(listedNames($this->get('/search?q=apple 16')))->toBe(['Điện thoại iPhone 16'])
            ->and(listedNames($this->get('/search?q=sony 16')))->toBe([]);
    });

    it('finds products by an active variant option or SKU', function () {
        $storage = Attribute::factory()->create(['code' => 'storage']);
        $gb512 = $storage->values()->create(['value' => ['vi' => '512GB']]);
        $iphone = Product::whereSlug('dien-thoai-iphone-16', 'vi')->firstOrFail();
        $iphone->variants()->first()->options()->attach($gb512);
        $iphone->variants()->first()->update(['sku' => 'IP16-XYZ']);

        expect(listedNames($this->get('/search?q=iphone 512gb')))->toBe(['Điện thoại iPhone 16'])
            ->and(listedNames($this->get('/search?q=ip16-xyz')))->toBe(['Điện thoại iPhone 16']);

        $iphone->variants()->update(['is_active' => false]);
        $iphone->variants()->create(['sku' => 'IP16-OTHER', 'price' => 1, 'stock' => 1]);
        expect(listedNames($this->get('/search?q=512gb')))->toBe([]);
    });

    it('shows the keyword in the title and keeps search pages out of search engines', function () {
        $this->get('/search?q=sony')
            ->assertSee('Kết quả tìm kiếm cho “sony”')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        $this->get('/en/search?q=sony')->assertSee('Search results for “sony”');
    });

    it('shows a message when nothing matches', function () {
        $this->get('/search?q=nokia')
            ->assertOk()
            ->assertSee('Không tìm thấy sản phẩm nào')
            ->assertSee('Hãy thử từ khóa khác hoặc bỏ bớt bộ lọc.');
    });

    it('redirects an empty search to all products, keeping the filters', function () {
        $this->get('/search?q=+++&brand[]=apple')->assertRedirect(url('/products?brand%5B0%5D=apple'));
        $this->get('/en/search')->assertRedirect(url('/en/products'));
    });

    it('treats SQL wildcards in the keyword as plain characters', function () {
        expect(listedNames($this->get('/search?q=%25')))->toBe([])
            ->and(listedNames($this->get('/search?q=_')))->toBe([]);
    });

    it('handles a very long keyword', function () {
        $this->get('/search?q='.str_repeat('iphone', 100))->assertOk()->assertSee('Không tìm thấy sản phẩm nào');
    });

    it('searches within the filters', function () {
        expect(listedNames($this->get('/search?q=1&brand[]=sony')))->toBe(['WH-1000XM5']);
    });
});

describe('filters', function () {
    it('filters by one or several brands', function () {
        shopProduct(['name' => 'Apple One', 'brand_id' => $this->apple->id, 'category_id' => $this->phones->id]);
        shopProduct(['name' => 'Sony One', 'brand_id' => $this->sony->id, 'category_id' => $this->phones->id]);
        shopProduct(['name' => 'Other One', 'category_id' => $this->phones->id]);

        expect(listedNames($this->get('/products?brand[]=apple')))->toBe(['Apple One'])
            ->and(listedNames($this->get('/products?brand[]=apple&brand[]=sony&sort=newest')))->toEqualCanonicalizing(['Apple One', 'Sony One'])
            ->and(listedNames($this->get('/products?brand[]=nokia')))->toBe([]);
    });

    it('filters by the cheapest active price, bounds included', function () {
        shopProduct(['name' => 'Five', 'category_id' => $this->phones->id], price: 5_000_000);
        shopProduct(['name' => 'Ten', 'category_id' => $this->phones->id], price: 10_000_000);
        $twenty = shopProduct(['name' => 'Twenty', 'category_id' => $this->phones->id], price: 20_000_000);
        $twenty->variants()->create(['sku' => 'HIDDEN-CHEAP', 'price' => 7_000_000, 'stock' => 1, 'is_active' => false]);

        expect(listedNames($this->get('/products?price_min=5000000&price_max=10000000&sort=price_asc')))->toBe(['Five', 'Ten'])
            ->and(listedNames($this->get('/products?price_min=10000000&price_max=10000000')))->toBe(['Ten'])
            ->and(listedNames($this->get('/products?price_min=15000000')))->toBe(['Twenty'])
            ->and(listedNames($this->get('/products?price_max=5.000.000')))->toBe(['Five']);
    });

    it('swaps reversed price bounds and ignores invalid ones', function () {
        shopProduct(['name' => 'Five', 'category_id' => $this->phones->id], price: 5_000_000);
        shopProduct(['name' => 'Twenty', 'category_id' => $this->phones->id], price: 20_000_000);

        expect(listedNames($this->get('/products?price_min=10000000&price_max=1000000')))->toBe(['Five'])
            ->and(listedNames($this->get('/products?price_min=abc&price_max=-1&sort=price_asc')))->toBe(['Five', 'Twenty']);
    });

    it('filters by average approved rating', function () {
        $great = shopProduct(['name' => 'Great', 'category_id' => $this->phones->id]);
        review($great, 5);
        review($great, 4);
        $poor = shopProduct(['name' => 'Poor', 'category_id' => $this->phones->id]);
        review($poor, 2);
        review($poor, 5, ReviewStatus::Pending);
        review($poor, 5, ReviewStatus::Hidden);
        shopProduct(['name' => 'Unrated', 'category_id' => $this->phones->id]);

        expect(listedNames($this->get('/products?rating=4')))->toBe(['Great'])
            ->and(listedNames($this->get('/products?rating=5')))->toBe([])
            ->and(listedNames($this->get('/products?rating=9')))->toHaveCount(3);
    });

    it('shows only products with an active variant in stock', function () {
        shopProduct(['name' => 'Available', 'category_id' => $this->phones->id], stock: 1);
        shopProduct(['name' => 'Sold Out', 'category_id' => $this->phones->id], stock: 0);
        $inactiveStock = shopProduct(['name' => 'Inactive Stock', 'category_id' => $this->phones->id], stock: 0);
        $inactiveStock->variants()->create(['sku' => 'OFF-STOCK', 'price' => 1, 'stock' => 5, 'is_active' => false]);

        expect(listedNames($this->get('/products?in_stock=1')))->toBe(['Available']);
        $this->get('/products')->assertSee('Sold Out')->assertSee('Hết hàng');
    });

    it('combines filters and shows removable chips for them', function () {
        shopProduct(['name' => 'Match', 'brand_id' => $this->apple->id, 'category_id' => $this->phones->id], price: 8_000_000);
        shopProduct(['name' => 'Too Expensive', 'brand_id' => $this->apple->id, 'category_id' => $this->phones->id], price: 30_000_000);
        shopProduct(['name' => 'Wrong Brand', 'brand_id' => $this->sony->id, 'category_id' => $this->phones->id], price: 8_000_000);

        $response = $this->get('/products?brand[]=apple&price_max=10000000&in_stock=1');

        expect(listedNames($response))->toBe(['Match']);
        $response->assertSee('Còn hàng')
            ->assertSee('Dưới 10 triệu')
            ->assertSee('href="'.url('/products?price_max=10000000&amp;in_stock=1').'"', false) // remove "Apple"
            ->assertSee('Xóa tất cả')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    });

    it('offers only the brands and categories that have products in the results', function () {
        shopProduct(['name' => 'Apple Phone', 'brand_id' => $this->apple->id, 'category_id' => $this->phones->id]);
        $unused = Brand::factory()->create(['name' => 'Unused Brand']);
        $inactive = Brand::factory()->create(['name' => 'Inactive Brand', 'is_active' => false]);
        shopProduct(['name' => 'Inactive Brand Phone', 'brand_id' => $inactive->id, 'category_id' => $this->phones->id]);

        $response = $this->get('/products');
        expect($response->viewData('brands')->pluck('name')->all())->toBe(['Apple'])
            ->and($response->viewData('categories')->pluck('id')->all())->toBe([$this->phones->id]);
        $response->assertSee('Inactive Brand Phone')->assertDontSee('Unused Brand');

        expect($this->get('/search?q=nothing-matches')->viewData('brands'))->toBeEmpty();
    });

    it('ignores spec filters outside a category page', function () {
        shopProduct(['name' => 'Any', 'category_id' => $this->phones->id]);

        expect(listedNames($this->get('/products?spec[ram][]=1')))->toBe(['Any']);
    });
});

describe('sorting', function () {
    beforeEach(function () {
        $this->cheap = shopProduct(['name' => 'Cheap', 'category_id' => $this->phones->id, 'sold_count' => 5, 'created_at' => now()->subDays(3)], price: 1_000_000);
        $this->mid = shopProduct(['name' => 'Mid', 'category_id' => $this->phones->id, 'sold_count' => 50, 'is_featured' => true, 'created_at' => now()->subDays(1)], price: 5_000_000);
        $this->pricey = shopProduct(['name' => 'Pricey', 'category_id' => $this->phones->id, 'sold_count' => 20, 'created_at' => now()->subDays(2)], price: 9_000_000);
    });

    it('sorts featured products first, then by sales, by default', function () {
        expect(listedNames($this->get('/products')))->toBe(['Mid', 'Pricey', 'Cheap']);
    });

    it('sorts by the chosen order', function (string $sort, array $expected) {
        expect(listedNames($this->get("/products?sort=$sort")))->toBe($expected);
    })->with([
        'best selling' => ['best_selling', ['Mid', 'Pricey', 'Cheap']],
        'newest' => ['newest', ['Mid', 'Pricey', 'Cheap']],
        'price low to high' => ['price_asc', ['Cheap', 'Mid', 'Pricey']],
        'price high to low' => ['price_desc', ['Pricey', 'Mid', 'Cheap']],
    ]);

    it('sorts by average approved rating, unrated last', function () {
        review($this->cheap, 5);
        review($this->pricey, 3);
        review($this->mid, 5, ReviewStatus::Pending);

        expect(listedNames($this->get('/products?sort=rating')))->toBe(['Cheap', 'Pricey', 'Mid']);
    });

    it('falls back to the default order for an unknown sort', function () {
        expect(listedNames($this->get('/products?sort=drop table')))->toBe(['Mid', 'Pricey', 'Cheap']);
    });

    it('marks the current sort order and keeps the filters in the sort links', function () {
        $this->get('/products?sort=price_asc&in_stock=1')
            ->assertSee('Giá thấp đến cao')
            ->assertSee('href="'.url('/products?in_stock=1&amp;sort=price_desc').'"', false)
            ->assertSee('aria-current="true"', false);

        $this->get('/en/products')->assertSee('Price: low to high');
    });
});
