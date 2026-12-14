<?php

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Services\ProductDetailService;

beforeEach(function () {
    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->apple = Brand::factory()->create(['name' => 'Apple', 'slug' => 'apple']);

    $this->product = shopProduct([
        'name' => ['vi' => 'Điện thoại X', 'en' => 'Phone X'],
        'slug' => ['vi' => 'dien-thoai-x', 'en' => 'phone-x'],
        'short_description' => ['vi' => 'Mô tả ngắn tiếng Việt', 'en' => 'English short description'],
        'description' => ['vi' => '<p>Mô tả <strong>đầy đủ</strong></p>', 'en' => '<p>Full <strong>description</strong></p>'],
        'category_id' => $this->phones->id,
        'brand_id' => $this->apple->id,
        'warranty_months' => 18,
    ], price: 20_000_000);
    $this->product->variants()->update(['sku' => 'PX-128']);
});

function productReview(Product $product, int $rating, ReviewStatus $status = ReviewStatus::Approved, array $attributes = []): Review
{
    return Review::create([
        'user_id' => User::factory()->create()->id, 'product_id' => $product->id,
        'rating' => $rating, 'status' => $status, ...$attributes,
    ]);
}

/** A product with Storage x Color variants: [128GB Black (default), 128GB White, 256GB Black]. */
function variantProduct(Category $category): array
{
    $storage = Attribute::factory()->create(['code' => 'storage', 'name' => ['vi' => 'Dung lượng', 'en' => 'Storage'], 'sort_order' => 1]);
    $color = Attribute::factory()->create(['code' => 'color', 'name' => ['vi' => 'Màu sắc', 'en' => 'Color'], 'sort_order' => 2]);
    $gb128 = $storage->values()->create(['value' => ['vi' => '128GB', 'en' => '128GB'], 'sort_order' => 1]);
    $gb256 = $storage->values()->create(['value' => ['vi' => '256GB', 'en' => '256GB'], 'sort_order' => 2]);
    $black = $color->values()->create(['value' => ['vi' => 'Đen', 'en' => 'Black'], 'color_hex' => '#000000']);
    $white = $color->values()->create(['value' => ['vi' => 'Trắng', 'en' => 'White'], 'color_hex' => '#ffffff']);

    $product = shopProduct(['name' => 'Phone V', 'category_id' => $category->id], price: 20_000_000);
    $v1 = $product->variants()->first();
    $v1->update(['sku' => 'V-128-BLK']);
    $v1->options()->attach([$gb128->id, $black->id]);
    $v2 = $product->variants()->create(['sku' => 'V-128-WHT', 'price' => 20_500_000, 'stock' => 0, 'sort_order' => 1]);
    $v2->options()->attach([$gb128->id, $white->id]);
    $v3 = $product->variants()->create(['sku' => 'V-256-BLK', 'price' => 24_000_000, 'stock' => 3, 'sort_order' => 2]);
    $v3->options()->attach([$gb256->id, $black->id]);

    return compact('product', 'v1', 'v2', 'v3', 'storage', 'color', 'gb128', 'gb256', 'black', 'white');
}

describe('page', function () {
    it('shows the product with brand, price, SKU, short description and warranty', function () {
        $this->get('/product/dien-thoai-x')
            ->assertOk()
            ->assertSee('<html lang="vi">', false)
            ->assertSee('<h1 class="mt-1 text-2xl font-bold text-gray-900 sm:text-3xl">Điện thoại X</h1>', false)
            ->assertSee('Apple')
            ->assertSee('20.000.000 ₫')
            ->assertSee('PX-128')
            ->assertSee('Mô tả ngắn tiếng Việt')
            ->assertSee('Bảo hành 18 tháng')
            ->assertSee('<strong>đầy đủ</strong>', false)
            ->assertSee('<title>Điện thoại X · ', false);
    });

    it('uses the meta title and description when set', function () {
        $this->product->update(['meta_title' => ['vi' => 'Mua Điện thoại X giá tốt'], 'meta_description' => ['vi' => 'Mô tả SEO']]);

        $this->get('/product/dien-thoai-x')
            ->assertSee('<title>Mua Điện thoại X giá tốt · ', false)
            ->assertSee('<meta name="description" content="Mô tả SEO">', false);
    });

    it('is served in English under /en with the English slug and content', function () {
        $this->get('/en/product/phone-x')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Phone X')
            ->assertSee('English short description')
            ->assertSee('18-month warranty')
            ->assertSee('<strong>description</strong>', false)
            ->assertDontSee('Mô tả ngắn tiếng Việt')
            ->assertSee('hreflang="vi" href="'.url('/product/dien-thoai-x').'"', false)
            ->assertSee('hreflang="en" href="'.url('/en/product/phone-x').'"', false);
    });

    it('links the language switcher to the other language slug', function () {
        $this->get('/product/dien-thoai-x')
            ->assertSee('href="'.url('/en/product/phone-x').'"', false);
    });

    it('redirects a slug of the other language to this language URL, keeping the query', function () {
        $this->get('/product/phone-x?variant=5')->assertRedirect(url('/product/dien-thoai-x?variant=5'))->assertStatus(301);
        $this->get('/en/product/dien-thoai-x')->assertRedirect(url('/en/product/phone-x'))->assertStatus(301);
    });

    it('can be viewed by guests and signed-in customers', function () {
        $this->get('/product/dien-thoai-x')->assertOk();
        $this->actingAs(User::factory()->create())->get('/product/dien-thoai-x')->assertOk();
    });

    it('shows breadcrumbs with the parent categories', function () {
        $parent = Category::factory()->create(['name' => ['vi' => 'Thiết bị', 'en' => 'Devices'], 'slug' => ['vi' => 'thiet-bi', 'en' => 'devices']]);
        $this->phones->update(['parent_id' => $parent->id]);

        $this->get('/product/dien-thoai-x')
            ->assertSeeInOrder(['Trang chủ', 'href="'.url('/category/thiet-bi').'"', 'Thiết bị', 'href="'.url('/category/dien-thoai').'"', 'Điện thoại'], false);
    });
});

describe('not found', function () {
    it('returns 404 for an unknown slug', function () {
        $this->get('/product/khong-ton-tai')->assertNotFound();
    });

    it('returns 404 for a draft or hidden product', function (ProductStatus $status) {
        $this->product->update(['status' => $status]);

        $this->get('/product/dien-thoai-x')->assertNotFound();
    })->with(fn () => array_filter(ProductStatus::cases(), fn ($s) => $s !== ProductStatus::Active));

    it('returns 404 for a deleted product', function () {
        $this->product->delete();

        $this->get('/product/dien-thoai-x')->assertNotFound();
        $this->get('/en/product/phone-x')->assertNotFound();
    });

    it('returns 404 when the category or a parent category is hidden', function () {
        $this->phones->update(['is_active' => false]);
        $this->get('/product/dien-thoai-x')->assertNotFound();

        $parent = Category::factory()->create(['is_active' => false]);
        $this->phones->update(['is_active' => true, 'parent_id' => $parent->id]);
        $this->get('/product/dien-thoai-x')->assertNotFound();
    });

    it('returns 404 when no variant is for sale', function () {
        $this->product->variants()->update(['is_active' => false]);

        $this->get('/product/dien-thoai-x')->assertNotFound();
    });
});

describe('variants', function () {
    it('lists the options of the active variants and selects the default variant', function () {
        $data = variantProduct($this->phones);
        $data['product']->variants()->create(['sku' => 'V-OFF', 'price' => 1_000_000, 'stock' => 5, 'is_active' => false]);

        $response = $this->get('/product/phone-v')->assertOk();

        expect($response->viewData('variants')->pluck('sku')->all())->toBe(['V-128-BLK', 'V-128-WHT', 'V-256-BLK'])
            ->and($response->viewData('selectedVariant')->id)->toBe($data['v1']->id);

        $groups = $response->viewData('optionGroups');
        expect(collect($groups)->map(fn ($g) => $g['attribute']->code)->all())->toBe(['storage', 'color'])
            ->and(collect($groups[0]['values'])->pluck('value')->all())->toBe(['128GB', '256GB'])
            ->and(collect($groups[1]['values'])->pluck('value')->all())->toBe(['Đen', 'Trắng']);

        $response->assertSee('data-option="'.$data['gb256']->id.'"', false)
            ->assertSeeInOrder(['Dung lượng', '128GB', '256GB', 'Màu sắc', 'Đen', 'Trắng'])
            ->assertDontSee('V-OFF')
            ->assertSee('V-128-BLK');
    });

    it('selects the variant given in the URL', function () {
        $data = variantProduct($this->phones);

        $response = $this->get('/product/phone-v?variant='.$data['v3']->id)->assertOk();

        expect($response->viewData('selectedVariant')->id)->toBe($data['v3']->id);
        $response->assertSee('<span class="text-3xl font-bold text-red-600" x-text="current.price" data-price>24.000.000 ₫</span>', false);
    });

    it('falls back to the default variant for a bad variant in the URL', function (string $variant) {
        $data = variantProduct($this->phones);
        $other = shopProduct(['name' => 'Other', 'category_id' => $this->phones->id])->variants()->first();
        $inactive = $data['product']->variants()->create(['sku' => 'V-OFF', 'price' => 1, 'stock' => 1, 'is_active' => false]);
        $variant = strtr($variant, ['{other}' => $other->id, '{inactive}' => $inactive->id]);

        $response = $this->get('/product/phone-v?variant='.urlencode($variant))->assertOk();

        expect($response->viewData('selectedVariant')->id)->toBe($data['v1']->id);
    })->with(['abc', '999999', '{other}', '{inactive}', '-1', '1.5']);

    it('ignores an array as the variant parameter', function () {
        variantProduct($this->phones);

        $this->get('/product/phone-v?variant[]=1')->assertOk();
    });

    it('selects the cheapest active variant when the default one is inactive', function () {
        $data = variantProduct($this->phones);
        $data['v1']->update(['is_active' => false]);

        $response = $this->get('/product/phone-v')->assertOk();

        expect($response->viewData('selectedVariant')->id)->toBe($data['v2']->id);
    });

    it('shows an out-of-stock variant as unavailable with the buy button disabled', function () {
        $data = variantProduct($this->phones);

        $this->get('/product/phone-v?variant='.$data['v2']->id)
            ->assertOk()
            ->assertSeeInOrder(['data-add-to-cart', 'Hết hàng'], false)
            ->assertSee('data-add-to-cart', false);

        $this->get('/product/phone-v')
            ->assertSeeInOrder(['data-add-to-cart', 'Thêm vào giỏ hàng'], false);
    });

    it('shows the page when every variant is out of stock', function () {
        $this->product->variants()->update(['stock' => 0]);

        $this->get('/product/dien-thoai-x')->assertOk()->assertSee('Hết hàng');
    });

    it('shows the compare-at price and the discount', function () {
        $this->product->variants()->update(['compare_at_price' => 25_000_000]);

        $this->get('/product/dien-thoai-x')
            ->assertSee('25.000.000 ₫')
            ->assertSee('-<span x-text="current.discount">20</span>%', false);
    });

    it('hides the compare-at price when it is not higher than the price', function () {
        $this->product->variants()->update(['compare_at_price' => 20_000_000]);

        $html = $this->get('/product/dien-thoai-x')->assertOk()->getContent();

        expect($html)->toMatch('/x-text="current.compare"\s+x-cloak\s*><\/span>/')
            ->not->toMatch('/line-through[^>]*>\s*20\.000\.000/');
    });
});

describe('specs and description', function () {
    it('lists the product specs in the order of the category specs, with units and translations', function () {
        $chip = Attribute::factory()->create(['name' => ['vi' => 'Chip', 'en' => 'Chip'], 'type' => AttributeType::Text, 'sort_order' => 1]);
        $screen = Attribute::factory()->create(['name' => ['vi' => 'Màn hình', 'en' => 'Screen'], 'type' => AttributeType::Number, 'unit' => 'inch', 'sort_order' => 2]);
        $ram = Attribute::factory()->create(['name' => ['vi' => 'RAM', 'en' => 'RAM'], 'sort_order' => 3]);
        $nfc = Attribute::factory()->create(['name' => ['vi' => 'NFC', 'en' => 'NFC'], 'type' => AttributeType::Boolean, 'sort_order' => 4]);
        $empty = Attribute::factory()->create(['name' => ['vi' => 'Trống', 'en' => 'Empty'], 'type' => AttributeType::Text]);
        $gb8 = $ram->values()->create(['value' => ['vi' => '8GB', 'en' => '8GB']]);
        // The category lists RAM first, then the screen; the chip is not in the category's list.
        $this->phones->specs()->attach([$ram->id => ['sort_order' => 1], $screen->id => ['sort_order' => 2], $nfc->id => ['sort_order' => 3]]);

        $this->product->attributeValues()->createMany([
            ['attribute_id' => $chip->id, 'value' => ['vi' => 'Chip tiếng Việt', 'en' => 'English chip']],
            ['attribute_id' => $screen->id, 'value' => ['vi' => '6.1']],
            ['attribute_id' => $ram->id, 'attribute_value_id' => $gb8->id],
            ['attribute_id' => $nfc->id, 'value' => ['vi' => '1']],
            ['attribute_id' => $empty->id, 'value' => ['vi' => '']],
        ]);

        $vi = $this->get('/product/dien-thoai-x')->assertOk();
        expect($vi->viewData('specs'))->toBe([['RAM', '8GB'], ['Màn hình', '6.1 inch'], ['NFC', 'Có hỗ trợ'], ['Chip', 'Chip tiếng Việt']]);
        $vi->assertSeeInOrder(['Thông số kỹ thuật', 'RAM', '8GB', 'Màn hình', '6.1 inch', 'NFC', 'Có hỗ trợ', 'Chip', 'Chip tiếng Việt'])
            ->assertDontSee('Trống');

        expect($this->get('/en/product/phone-x')->viewData('specs'))
            ->toBe([['RAM', '8GB'], ['Screen', '6.1 inch'], ['NFC', 'Supported'], ['Chip', 'English chip']]);
    });

    it('says when there are no specs or description', function () {
        $this->product->update(['description' => ['vi' => '', 'en' => '']]);

        $this->get('/product/dien-thoai-x')->assertSee('Chưa có thông số kỹ thuật.')->assertSee('Chưa có mô tả.');
    });

    it('removes scripts, event handlers and javascript links from the description', function () {
        $this->product->update(['description' => ['vi' => '<h2>Tiêu đề</h2><p onclick="steal()">Đoạn <a href="javascript:alert(1)">xấu</a> <a href="https://example.com">tốt</a></p><script>alert("x")</script><img src="x" onerror="alert(2)"><ul><li>Một</li></ul>']]);

        $response = $this->get('/product/dien-thoai-x')->assertOk();

        expect($response->viewData('description'))
            ->toContain('<h2>Tiêu đề</h2>', '<li>Một</li>', 'href="https://example.com"')
            ->not->toContain('<script', 'onclick', 'onerror', 'javascript:', 'steal()');
        $response->assertDontSee('alert("x")', false)->assertDontSee('javascript:alert', false);
    });
});

describe('reviews', function () {
    it('shows only approved reviews with the average, count and breakdown', function () {
        productReview($this->product, 5, attributes: ['content' => 'Máy rất tốt']);
        productReview($this->product, 4);
        productReview($this->product, 4);
        productReview($this->product, 1, ReviewStatus::Pending, ['content' => 'Đang chờ duyệt']);
        productReview($this->product, 1, ReviewStatus::Hidden, ['content' => 'Đã bị ẩn']);

        $response = $this->get('/product/dien-thoai-x')->assertOk();

        expect($response->viewData('ratingAverage'))->toBe(4.3)
            ->and($response->viewData('ratingCount'))->toBe(3)
            ->and($response->viewData('ratingBreakdown'))->toBe([5 => 1, 4 => 2, 3 => 0, 2 => 0, 1 => 0])
            ->and($response->viewData('reviews')->total())->toBe(3);
        $response->assertSee('Máy rất tốt')
            ->assertSee('3 đánh giá')
            ->assertDontSee('Đang chờ duyệt')
            ->assertDontSee('Đã bị ẩn');
    });

    it('escapes review content', function () {
        productReview($this->product, 5, attributes: ['content' => '<script>alert(1)</script>']);

        $this->get('/product/dien-thoai-x')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    });

    it('says when there are no reviews', function () {
        $this->get('/product/dien-thoai-x')->assertSee('Chưa có đánh giá.');
        $this->get('/en/product/phone-x')->assertSee('No reviews yet.');
    });

    it('pages the reviews, newest first', function () {
        foreach (range(1, ProductDetailService::REVIEWS_PER_PAGE + 2) as $i) {
            productReview($this->product, 5, attributes: ['content' => "Review $i"])->forceFill(['created_at' => now()->subDays(100 - $i)])->save();
        }

        $first = $this->get('/product/dien-thoai-x')->assertOk();
        expect($first->viewData('reviews')->count())->toBe(ProductDetailService::REVIEWS_PER_PAGE)
            ->and($first->viewData('reviews')->first()->content)->toBe('Review 12');
        $first->assertSee('reviews_page=2', false);

        $second = $this->get('/product/dien-thoai-x?reviews_page=2')->assertOk();
        expect($second->viewData('reviews')->pluck('content')->all())->toBe(['Review 2', 'Review 1']);
    });
});

describe('related products', function () {
    it('shows visible products of the same category, without the product itself, at most 8', function () {
        foreach (range(1, ProductDetailService::RELATED_LIMIT + 1) as $i) {
            shopProduct(['name' => "Related $i", 'category_id' => $this->phones->id, 'sold_count' => $i]);
        }
        shopProduct(['name' => 'Draft One', 'category_id' => $this->phones->id, 'status' => ProductStatus::Draft, 'sold_count' => 999]);
        shopProduct(['name' => 'Other Category', 'category_id' => Category::factory()->create()->id, 'sold_count' => 999]);

        $response = $this->get('/product/dien-thoai-x')->assertOk();
        $names = $response->viewData('related')->map(fn (Product $p) => $p->getTranslation('name', 'vi'))->all();

        expect($names)->toHaveCount(ProductDetailService::RELATED_LIMIT)
            ->and($names[0])->toBe('Related 9')
            ->and($names)->not->toContain('Điện thoại X', 'Draft One', 'Other Category', 'Related 1');
        $response->assertSee('Sản phẩm liên quan');
    });

    it('hides the section when there are no related products', function () {
        $this->get('/product/dien-thoai-x')->assertDontSee('Sản phẩm liên quan');
    });
});

describe('product cards', function () {
    it('link to the product page in each language', function () {
        $this->get('/products')->assertSee('href="'.url('/product/dien-thoai-x').'"', false);
        $this->get('/en/products')->assertSee('href="'.url('/en/product/phone-x').'"', false);
        $this->get('/')->assertSee('href="'.url('/product/dien-thoai-x').'"', false);
    });
});

it('selects variants with the service rules', function () {
    $variants = collect([
        new ProductVariant(['price' => 300, 'is_default' => false]),
        new ProductVariant(['price' => 100, 'is_default' => false]),
    ])->each(fn ($v, $i) => $v->id = $i + 1);

    $service = new ProductDetailService;

    expect($service->selectVariant($variants, null)->id)->toBe(2)
        ->and($service->selectVariant($variants, '1')->id)->toBe(1)
        ->and($service->selectVariant($variants, ['1'])->id)->toBe(2);
});
