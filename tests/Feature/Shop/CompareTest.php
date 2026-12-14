<?php

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Review;
use App\Models\User;
use App\Services\CompareService;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->laptops = Category::factory()->create(['name' => ['vi' => 'Laptop', 'en' => 'Laptops'], 'slug' => ['vi' => 'laptop', 'en' => 'laptops']]);
    $apple = Brand::factory()->create(['name' => 'Apple']);
    $samsung = Brand::factory()->create(['name' => 'Samsung']);

    $this->a = shopProduct(['name' => ['vi' => 'Điện thoại A', 'en' => 'Phone A'], 'slug' => ['vi' => 'dien-thoai-a', 'en' => 'phone-a'],
        'category_id' => $this->phones->id, 'brand_id' => $apple->id, 'warranty_months' => 12], price: 20_000_000);
    $this->b = shopProduct(['name' => ['vi' => 'Điện thoại B', 'en' => 'Phone B'], 'slug' => ['vi' => 'dien-thoai-b', 'en' => 'phone-b'],
        'category_id' => $this->phones->id, 'brand_id' => $samsung->id, 'warranty_months' => 12], price: 15_000_000, stock: 0);
    $this->c = shopProduct(['name' => 'Phone C', 'category_id' => $this->phones->id, 'brand_id' => $samsung->id]);
    $this->d = shopProduct(['name' => 'Phone D', 'category_id' => $this->phones->id, 'brand_id' => $apple->id]);
    $this->laptop = shopProduct(['name' => 'Laptop L', 'category_id' => $this->laptops->id, 'brand_id' => $apple->id]);
});

function compareIds(): array
{
    return session('compare', []);
}

/** Specs RAM (select) and Screen (number, inch) on phones; A: 8GB / 6.1, B: 12GB / 6.1, Chip only on A. */
function compareSpecs(object $test): void
{
    $screen = Attribute::factory()->create(['name' => ['vi' => 'Màn hình', 'en' => 'Screen'], 'type' => AttributeType::Number, 'unit' => 'inch', 'sort_order' => 1]);
    $ram = Attribute::factory()->create(['name' => ['vi' => 'RAM', 'en' => 'RAM'], 'sort_order' => 2]);
    $chip = Attribute::factory()->create(['name' => ['vi' => 'Chip xử lý', 'en' => 'Processor'], 'type' => AttributeType::Text, 'sort_order' => 3]);
    $gb8 = $ram->values()->create(['value' => ['vi' => '8GB', 'en' => '8GB']]);
    $gb12 = $ram->values()->create(['value' => ['vi' => '12GB', 'en' => '12GB']]);
    // The category lists RAM before the screen.
    $test->phones->specs()->attach([$ram->id => ['sort_order' => 1], $screen->id => ['sort_order' => 2], $chip->id => ['sort_order' => 3]]);

    $test->a->attributeValues()->createMany([
        ['attribute_id' => $ram->id, 'attribute_value_id' => $gb8->id],
        ['attribute_id' => $screen->id, 'value' => ['vi' => '6.1']],
        ['attribute_id' => $chip->id, 'value' => ['vi' => 'Chip A tiếng Việt', 'en' => 'Chip A English']],
    ]);
    $test->b->attributeValues()->createMany([
        ['attribute_id' => $ram->id, 'attribute_value_id' => $gb12->id],
        ['attribute_id' => $screen->id, 'value' => ['vi' => '6.1']],
    ]);
}

/** Row values of the compare page, keyed by label. */
function compareRows($response): array
{
    return collect($response->viewData('rows'))->mapWithKeys(fn ($row) => [$row['label'] => $row])->all();
}

describe('adding', function () {
    it('adds a product and redirects back with a message', function () {
        $this->from('/product/dien-thoai-a')->post("/compare/{$this->a->id}")
            ->assertRedirect('/product/dien-thoai-a')
            ->assertSessionHas('compare_message', ['ok' => true, 'text' => 'Đã thêm vào danh sách so sánh.']);

        expect(compareIds())->toBe([$this->a->id]);
    });

    it('answers JSON with the whole list for the compare bar', function () {
        $this->postJson("/compare/{$this->a->id}");

        $this->postJson("/compare/{$this->b->id}")
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'result' => 'added',
                'message' => 'Đã thêm vào danh sách so sánh.',
                'items' => [
                    ['id' => $this->a->id, 'name' => 'Điện thoại A', 'url' => url('/product/dien-thoai-a'), 'remove_url' => url("/compare/{$this->a->id}")],
                    ['id' => $this->b->id, 'name' => 'Điện thoại B', 'url' => url('/product/dien-thoai-b')],
                ],
            ]);
    });

    it('answers in English with English names and URLs on /en', function () {
        $this->postJson("/en/compare/{$this->a->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Added to the comparison.')
            ->assertJsonPath('items.0.name', 'Phone A')
            ->assertJsonPath('items.0.url', url('/en/product/phone-a'))
            ->assertJsonPath('items.0.remove_url', url("/en/compare/{$this->a->id}"));
    });

    it('keeps a product once when it is added twice', function () {
        $this->postJson("/compare/{$this->a->id}");

        $this->postJson("/compare/{$this->a->id}")
            ->assertOk()
            ->assertJson(['ok' => true, 'result' => 'already_added', 'message' => 'Sản phẩm này đã có trong danh sách so sánh.']);

        expect(compareIds())->toBe([$this->a->id]);
    });

    it('refuses a fourth product', function () {
        foreach ([$this->a, $this->b, $this->c] as $product) {
            $this->postJson("/compare/{$product->id}")->assertOk();
        }

        $this->postJson("/compare/{$this->d->id}")
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'result' => 'full', 'message' => 'Chỉ so sánh được tối đa 3 sản phẩm. Hãy bỏ bớt một sản phẩm để thêm sản phẩm khác.'])
            ->assertJsonCount(3, 'items');

        expect(compareIds())->toBe([$this->a->id, $this->b->id, $this->c->id]);
    });

    it('refuses a product of another category', function () {
        $this->postJson("/compare/{$this->a->id}");

        $this->postJson("/compare/{$this->laptop->id}")
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'result' => 'other_category', 'message' => 'Chỉ so sánh được các sản phẩm cùng danh mục.']);

        $this->from('/')->post("/compare/{$this->laptop->id}")
            ->assertRedirect('/')
            ->assertSessionHas('compare_message', ['ok' => false, 'text' => 'Chỉ so sánh được các sản phẩm cùng danh mục.']);

        expect(compareIds())->toBe([$this->a->id]);
    });

    it('starts a new list with the product when asked to replace', function () {
        $this->postJson("/compare/{$this->a->id}");
        $this->postJson("/compare/{$this->b->id}");

        $this->postJson("/compare/{$this->laptop->id}", ['replace' => 1])
            ->assertOk()
            ->assertJsonPath('items.0.id', $this->laptop->id)
            ->assertJsonCount(1, 'items');

        expect(compareIds())->toBe([$this->laptop->id]);
    });

    it('accepts an out-of-stock product', function () {
        $this->postJson("/compare/{$this->b->id}")->assertOk();

        expect(compareIds())->toBe([$this->b->id]);
    });

    it('returns 404 for products the shop does not show', function (Closure $hide) {
        $hide($this);

        $this->postJson("/compare/{$this->a->id}")->assertNotFound();
        expect(compareIds())->toBe([]);
    })->with([
        'draft' => [fn ($t) => $t->a->update(['status' => ProductStatus::Draft])],
        'inactive' => [fn ($t) => $t->a->update(['status' => ProductStatus::Inactive])],
        'deleted' => [fn ($t) => $t->a->delete()],
        'no active variant' => [fn ($t) => $t->a->variants()->update(['is_active' => false])],
        'inactive category' => [fn ($t) => $t->phones->update(['is_active' => false])],
    ]);

    it('returns 404 for unknown or non-numeric ids', function () {
        $this->postJson('/compare/999999')->assertNotFound();
        $this->post('/compare/abc')->assertNotFound();
        $this->post('/compare/-1')->assertNotFound();
    });

    it('works for signed-in customers too', function () {
        $this->actingAs(User::factory()->create())
            ->postJson("/compare/{$this->a->id}")->assertOk();

        expect(compareIds())->toBe([$this->a->id]);
    });

    it('only accepts POST to add', function () {
        $this->get("/compare/{$this->a->id}")->assertMethodNotAllowed();
    });
});

describe('removing', function () {
    beforeEach(function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);
    });

    it('removes a product', function () {
        $this->deleteJson("/compare/{$this->a->id}")
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Đã bỏ khỏi danh sách so sánh.'])
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $this->b->id);

        expect(compareIds())->toBe([$this->b->id]);
    });

    it('redirects back after removing from a plain form', function () {
        $this->from('/compare')->delete("/compare/{$this->a->id}")
            ->assertRedirect('/compare')
            ->assertSessionHas('compare_message', ['ok' => true, 'text' => 'Đã bỏ khỏi danh sách so sánh.']);
    });

    it('ignores a product that is not in the list', function () {
        $this->deleteJson("/compare/{$this->c->id}")->assertOk()->assertJsonCount(2, 'items');
        $this->deleteJson('/compare/999999')->assertOk();

        expect(compareIds())->toBe([$this->a->id, $this->b->id]);
    });

    it('can remove a product that has since been deleted', function () {
        $this->a->delete();

        $this->deleteJson("/compare/{$this->a->id}")->assertOk();
        expect(compareIds())->toBe([$this->b->id]);
    });

    it('clears the list', function () {
        $this->deleteJson('/en/compare')
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'The comparison list was cleared.', 'items' => []]);

        expect(compareIds())->toBe([]);
    });
});

describe('compare page', function () {
    it('shows an empty state when nothing is listed', function () {
        $this->get('/compare')
            ->assertOk()
            ->assertSee('<html lang="vi">', false)
            ->assertSee('<title>So sánh sản phẩm · ', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('Chưa có sản phẩm nào để so sánh')
            ->assertDontSee('data-compare-table', false);

        $this->get('/en/compare')->assertOk()->assertSee('No products to compare yet');
    });

    it('shows the listed products side by side in the order they were added', function () {
        $this->withSession(['compare' => [$this->b->id, $this->a->id]]);

        $response = $this->get('/compare')->assertOk();

        expect($response->viewData('products')->modelKeys())->toBe([$this->b->id, $this->a->id]);
        $response->assertSeeInOrder(['Điện thoại B', '15.000.000 ₫', 'Điện thoại A', '20.000.000 ₫'])
            ->assertSee('href="'.url('/product/dien-thoai-a').'"', false)
            ->assertSee('Danh mục')
            ->assertSee('2/3 sản phẩm')
            ->assertSee('Chỉ hiện điểm khác biệt')
            // One slot left: links to the category to pick another product.
            ->assertSee('Thêm sản phẩm')
            ->assertSee('href="'.url('/category/dien-thoai').'"', false);
    });

    it('shows each price in the product header and marks the lowest one', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $response = $this->get('/compare');
        $html = $response->getContent();

        expect($html)->toMatch('/data-compare-price="'.$this->a->id.'"[^>]*>\s*20\.000\.000 ₫/')
            ->toMatch('/data-compare-price="'.$this->b->id.'"[^>]*>\s*15\.000\.000 ₫/')
            ->and(substr_count($html, 'data-best-price'))->toBe(1)
            ->and(compareRows($response))->not->toHaveKey('Giá');
        $response->assertSeeInOrder(['data-compare-product="'.$this->b->id.'"', 'Giá tốt nhất'], false);
    });

    it('does not mark a lowest price when the prices are equal or only one product is listed', function () {
        $this->withSession(['compare' => [$this->c->id, $this->d->id]]); // both 10.000.000
        expect($this->get('/compare')->getContent())->not->toContain('data-best-price');

        $this->withSession(['compare' => [$this->a->id]]);
        expect($this->get('/compare')->getContent())->not->toContain('data-best-price');
    });

    it('compares brand, warranty and availability', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $rows = compareRows($this->get('/compare'));

        expect($rows['Thương hiệu']['values'])->toBe(['Apple', 'Samsung'])
            ->and($rows['Bảo hành']['values'])->toBe(['12 tháng', '12 tháng'])
            ->and($rows['Bảo hành']['same'])->toBeTrue()
            ->and($rows['Tình trạng']['values'])->toBe(['Còn hàng', 'Hết hàng'])
            // Nobody has reviews: no empty rating row.
            ->and($rows)->not->toHaveKey('Đánh giá');
    });

    it('compares ratings from approved reviews', function () {
        foreach ([[5, ReviewStatus::Approved], [4, ReviewStatus::Approved], [1, ReviewStatus::Pending]] as [$rating, $status]) {
            Review::create(['user_id' => User::factory()->create()->id, 'product_id' => $this->a->id, 'rating' => $rating, 'status' => $status]);
        }
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        expect(compareRows($this->get('/compare'))['Đánh giá']['values'])->toBe(['4.5/5 (2 đánh giá)', '']);
    });

    it('lines up specs in the category order with a dash for missing values', function () {
        compareSpecs($this);
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $response = $this->get('/compare')->assertOk();
        $rows = compareRows($response);

        expect(array_keys(array_filter($rows, fn ($row) => $row['group'] === 'specs')))->toBe(['RAM', 'Màn hình', 'Chip xử lý'])
            ->and($rows['RAM']['values'])->toBe(['8GB', '12GB'])
            ->and($rows['RAM']['same'])->toBeFalse()
            ->and($rows['Màn hình']['values'])->toBe(['6.1 inch', '6.1 inch'])
            ->and($rows['Màn hình']['same'])->toBeTrue()
            ->and($rows['Chip xử lý']['values'])->toBe(['Chip A tiếng Việt', '']);

        $response->assertSeeInOrder(['Thông số kỹ thuật', 'RAM', '8GB', '12GB', 'Màn hình', '6.1 inch', 'Chip xử lý', 'Chip A tiếng Việt', '—']);
    });

    it('marks rows whose values are all the same so they can be hidden', function () {
        compareSpecs($this);
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $html = $this->get('/compare')->getContent();

        expect(substr_count($html, 'data-same'))->toBe(2); // Warranty and Screen (Rating is empty for both, so it has no row)
    });

    it('groups the rows and counts the differences of each group', function () {
        compareSpecs($this);
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $this->get('/compare')
            ->assertSeeInOrder(['data-compare-group="general"', 'Thông tin chung', '2 điểm khác biệt', 'data-compare-group="specs"', 'Thông số kỹ thuật', '2 điểm khác biệt'], false)
            ->assertSee('Thông số khác nhau');
        $this->get('/en/compare')->assertSee('2 differences');
    });

    it('lets the whole group hide when nothing in it differs', function () {
        // Same brand, warranty and stock: nothing in the overview differs.
        $this->c->update(['brand_id' => $this->d->brand_id, 'warranty_months' => 12]);
        $this->d->update(['warranty_months' => 12]);
        $this->withSession(['compare' => [$this->c->id, $this->d->id]]);

        $html = $this->get('/compare')->assertOk()->getContent();

        expect($html)->toMatch('/data-compare-group="general"\s+x-show="! onlyDiff"/')
            ->not->toMatch('/data-compare-group="options"\s+x-show/');
    });

    it('shows the variant options each product is sold in', function () {
        $storage = Attribute::factory()->create(['name' => ['vi' => 'Dung lượng', 'en' => 'Storage'], 'sort_order' => 1]);
        $gb128 = $storage->values()->create(['value' => ['vi' => '128GB', 'en' => '128GB'], 'sort_order' => 1]);
        $gb256 = $storage->values()->create(['value' => ['vi' => '256GB', 'en' => '256GB'], 'sort_order' => 2]);
        $gb512 = $storage->values()->create(['value' => ['vi' => '512GB', 'en' => '512GB'], 'sort_order' => 3]);
        $this->a->variants()->first()->options()->attach($gb256->id);
        $this->a->variants()->create(['sku' => 'A-128', 'price' => 18_000_000, 'stock' => 1])->options()->attach($gb128->id);
        // Inactive variants are not offered.
        $this->a->variants()->create(['sku' => 'A-512', 'price' => 30_000_000, 'stock' => 1, 'is_active' => false])->options()->attach($gb512->id);
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $response = $this->get('/compare');
        $rows = compareRows($response);

        expect($rows['Dung lượng']['group'])->toBe('options')
            ->and($rows['Dung lượng']['values'])->toBe(['128GB, 256GB', ''])
            // Several versions: the header price is the lowest, "from".
            ->and($response->getContent())->toMatch('/data-compare-price="'.$this->a->id.'"[^>]*>\s*<span[^>]*>Từ<\/span>\s*18\.000\.000 ₫/');
    });

    it('shows English names, specs and labels on /en', function () {
        compareSpecs($this);
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $response = $this->get('/en/compare')->assertOk()->assertSee('<html lang="en">', false);
        $rows = compareRows($response);

        expect(array_keys($rows))->toContain('Brand', 'Warranty', 'Availability', 'Screen', 'Processor')
            ->and($rows['Processor']['values'])->toBe(['Chip A English', ''])
            ->and($rows['Warranty']['values'])->toBe(['12 months', '12 months'])
            ->and($rows['Availability']['values'])->toBe(['In stock', 'Out of stock']);
        $response->assertSee('Compare products')
            ->assertSee('href="'.url('/en/product/phone-a').'"', false)
            ->assertSee('href="'.url('/en/category/phones').'"', false)
            ->assertSee('2 of 3 products');
    });

    it('keeps the list when the customer switches language', function () {
        $this->post("/compare/{$this->a->id}");

        $this->get('/en/compare')->assertSee('Phone A');
    });

    it('asks for another product when only one is listed', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $this->get('/compare')->assertOk()
            ->assertSee('Thêm ít nhất một sản phẩm nữa để so sánh')
            ->assertDontSee('Chỉ hiện điểm khác biệt');
    });

    it('drops products the shop no longer shows', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id, $this->c->id]]);
        $this->b->update(['status' => ProductStatus::Draft]);
        $this->c->delete();

        $response = $this->get('/compare')->assertOk()->assertSee('Điện thoại A')->assertDontSee('Điện thoại B');

        expect($response->viewData('products')->modelKeys())->toBe([$this->a->id])
            ->and(compareIds())->toBe([$this->a->id]);
    });

    it('ignores junk in the session', function () {
        $this->withSession(['compare' => 'not-a-list'])->get('/compare')->assertOk()->assertSee('Chưa có sản phẩm nào để so sánh');
        $this->withSession(['compare' => ['x', 0, $this->a->id, $this->a->id]])->get('/compare')->assertOk();

        expect(compareIds())->toBe([$this->a->id]);
    });

    it('has remove buttons and a clear-all form', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $this->get('/compare')
            ->assertSee('action="'.url("/compare/{$this->a->id}").'"', false)
            ->assertSee('action="'.url('/compare').'"', false)
            ->assertSee('Xóa tất cả');
    });
});

describe('compare buttons and bar', function () {
    it('shows a compare button on product cards and on the product page', function () {
        $this->get('/products')->assertOk()
            ->assertSee('data-compare-button', false)
            ->assertSee('action="'.url("/compare/{$this->a->id}").'"', false)
            ->assertSee('So sánh');

        $this->get('/product/dien-thoai-a')->assertOk()
            ->assertSee('data-add="'.url("/compare/{$this->a->id}").'"', false);

        $this->get('/en/product/phone-a')->assertOk()
            ->assertSee('data-add="'.url("/en/compare/{$this->a->id}").'"', false)
            ->assertSee('Compare');
    });

    it('shows listed products as added, with a remove form', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $this->get('/product/dien-thoai-a')
            ->assertSee('>Đã thêm so sánh</span>', false)
            ->assertSee('aria-pressed="true"', false)
            ->assertSee('name="_method" value="DELETE"', false);

        // A product of another category (no related cards of A on its page).
        $this->get('/product/laptop-l')
            ->assertSee('aria-pressed="false"', false)
            ->assertDontSee('>Đã thêm so sánh</span>', false);
    });

    it('seeds the compare bar and header badge with the list', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id]]);

        $response = $this->get('/')->assertOk();

        expect($response->getContent())->toMatch('/data-compare-count>\s*2\s*</')
            // @js() encodes quotes as \u0022.
            ->toContain('\u0022id\u0022:'.$this->a->id.',', '\u0022id\u0022:'.$this->b->id.',');
        $response->assertSee('data-compare-bar', false)
            ->assertSee('window.compareState', false)
            ->assertSee('So sánh ngay')
            ->assertSee('href="'.url('/compare').'"', false);
    });

    it('passes the flash message to the compare toast', function () {
        $this->from('/products')->post("/compare/{$this->a->id}");

        $this->get('/products')->assertSee('Đã thêm vào danh sách so sánh.', false);
    });

    it('does not query products when the list is empty', function () {
        $service = app(CompareService::class);

        expect($service->summary())->toBe([])->and($service->ids())->toBe([]);
    });
});

/** How a URL looks inside @js() output (JSON in a JS string: slashes escaped twice). */
function jsUrl(string $path): string
{
    return str_replace('/', '\\\\\\/', url($path));
}

describe('product picker', function () {
    /** Ids of the suggested products, in order. */
    function suggestedIds(TestResponse $response): array
    {
        return array_column($response->json('items'), 'id');
    }

    it('suggests the other products of the listed category', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $response = $this->getJson('/compare/suggestions')
            ->assertOk()
            ->assertJson(['category' => 'Điện thoại', 'full' => false]);

        expect(suggestedIds($response))->toEqualCanonicalizing([$this->b->id, $this->c->id, $this->d->id])
            ->not->toContain($this->a->id, $this->laptop->id);
    });

    it('returns what a picker row needs', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $item = collect($this->getJson('/compare/suggestions')->json('items'))->firstWhere('id', $this->b->id);

        expect($item)->toBe([
            'id' => $this->b->id,
            'name' => 'Điện thoại B',
            'brand' => 'Samsung',
            'image' => '',
            'price' => '15.000.000 ₫',
            'from' => false,
            'in_stock' => false,
            'url' => url('/product/dien-thoai-b'),
            'add_url' => url("/compare/{$this->b->id}"),
        ]);
    });

    it('puts the products closest in price first, then the best sellers', function () {
        $this->c->forceFill(['sold_count' => 5])->save();
        $this->d->forceFill(['sold_count' => 50])->save();
        $close = shopProduct(['name' => 'Phone Close', 'category_id' => $this->phones->id], price: 21_000_000);
        $this->withSession(['compare' => [$this->a->id]]); // 20.000.000

        // 21M (1M away), B 15M (5M), then C and D at 10M by sales.
        expect(suggestedIds($this->getJson('/compare/suggestions')))
            ->toBe([$close->id, $this->b->id, $this->d->id, $this->c->id]);
    });

    it('filters by keyword like the shop search, accents optional', function () {
        $zeta = shopProduct(['name' => ['vi' => 'Điện thoại Zêta', 'en' => 'Zeta Phone'], 'slug' => ['vi' => 'dien-thoai-zeta', 'en' => 'zeta-phone'], 'category_id' => $this->phones->id]);
        $this->withSession(['compare' => [$this->a->id]]);

        expect(suggestedIds($this->getJson('/compare/suggestions?q=zeta')))->toBe([$zeta->id])
            ->and(suggestedIds($this->getJson('/compare/suggestions?q=Samsung')))->toEqualCanonicalizing([$this->b->id, $this->c->id])
            // Another category's product never comes back, even when it matches.
            ->and(suggestedIds($this->getJson('/compare/suggestions?q=Laptop')))->toBe([]);
    });

    it('ignores a keyword that is not text', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        expect(suggestedIds($this->getJson('/compare/suggestions?q[]=x')))->toHaveCount(3);
    });

    it('leaves out products the shop does not show', function () {
        $this->b->update(['status' => ProductStatus::Draft]);
        $this->c->variants()->update(['is_active' => false]);
        $this->d->delete();
        $this->withSession(['compare' => [$this->a->id]]);

        expect(suggestedIds($this->getJson('/compare/suggestions')))->toBe([]);
    });

    it('suggests at most 8 products', function () {
        foreach (range(1, 9) as $i) {
            shopProduct(['name' => "Extra $i", 'category_id' => $this->phones->id]);
        }
        $this->withSession(['compare' => [$this->a->id]]);

        expect($this->getJson('/compare/suggestions')->json('items'))->toHaveCount(CompareService::SUGGESTION_LIMIT);
    });

    it('suggests from every category, featured first, when nothing is listed', function () {
        $this->laptop->update(['is_featured' => true]);

        $response = $this->getJson('/compare/suggestions')->assertJson(['category' => null, 'full' => false]);

        expect(suggestedIds($response))->toHaveCount(5)->and(suggestedIds($response)[0])->toBe($this->laptop->id);
    });

    it('suggests nothing when the list is full', function () {
        $this->withSession(['compare' => [$this->a->id, $this->b->id, $this->c->id]]);

        $this->getJson('/compare/suggestions')->assertOk()->assertJson(['category' => 'Điện thoại', 'full' => true, 'items' => []]);
    });

    it('answers in English on /en', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $item = collect($this->getJson('/en/compare/suggestions')->assertJsonPath('category', 'Phones')->json('items'))
            ->firstWhere('id', $this->b->id);

        expect($item['name'])->toBe('Phone B')
            ->and($item['url'])->toBe(url('/en/product/phone-b'))
            ->and($item['add_url'])->toBe(url("/en/compare/{$this->b->id}"))
            ->and($item['price'])->toBe('15.000.000 ₫');
    });

    it('lets a suggested product be added', function () {
        $this->withSession(['compare' => [$this->a->id]]);
        $item = $this->getJson('/compare/suggestions')->json('items.0');

        $this->postJson($item['add_url'])->assertOk()->assertJsonPath('result', 'added');

        expect(compareIds())->toBe([$this->a->id, $item['id']])
            ->and(suggestedIds($this->getJson('/compare/suggestions')))->not->toContain($item['id']);
    });

    it('opens the picker from the empty slots of the compare page and the compare bar', function () {
        $this->withSession(['compare' => [$this->a->id]]);

        $this->get('/compare')->assertOk()
            ->assertSee('data-compare-picker', false)
            ->assertSee('@click.prevent="$store.compare.openPicker()"', false)
            ->assertSee('Thêm sản phẩm để so sánh')
            ->assertSee(jsUrl('/compare/suggestions'), false);

        $this->get('/products')->assertOk()
            ->assertSee('data-compare-open-picker', false)
            ->assertSee('data-compare-picker', false);

        $this->get('/en/compare')->assertSee('Add a product to compare')
            ->assertSee(jsUrl('/en/compare/suggestions'), false);
    });
});
