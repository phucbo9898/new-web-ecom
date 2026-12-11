<?php

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Http\Controllers\Admin\ProductController;
use App\Models\Admin;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('public');

    // Phones: color + storage (select), chip (text, required), screen (number), nfc (boolean).
    $this->color = Attribute::factory()->create(['code' => 'color', 'name' => ['vi' => 'Màu sắc', 'en' => 'Color'], 'type' => AttributeType::Select]);
    [$this->black, $this->white] = $this->color->values()->createMany([['value' => ['vi' => 'Đen']], ['value' => ['vi' => 'Trắng']]])->all();
    $this->storage = Attribute::factory()->create(['code' => 'storage', 'name' => ['vi' => 'Dung lượng', 'en' => 'Storage'], 'type' => AttributeType::Select]);
    [$this->gb128, $this->gb256] = $this->storage->values()->createMany([['value' => ['vi' => '128GB']], ['value' => ['vi' => '256GB']]])->all();
    $this->chip = Attribute::factory()->create(['code' => 'chip', 'name' => ['vi' => 'Chip', 'en' => 'Chipset'], 'type' => AttributeType::Text]);
    $this->screen = Attribute::factory()->create(['code' => 'screen', 'name' => ['vi' => 'Màn hình', 'en' => 'Screen'], 'type' => AttributeType::Number, 'unit' => 'inch']);
    $this->nfc = Attribute::factory()->create(['code' => 'nfc', 'name' => ['vi' => 'NFC', 'en' => 'NFC'], 'type' => AttributeType::Boolean]);

    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones']]);
    $this->phones->specs()->attach([
        $this->color->id => ['sort_order' => 0, 'is_required' => false],
        $this->storage->id => ['sort_order' => 1, 'is_required' => false],
        $this->chip->id => ['sort_order' => 2, 'is_required' => true],
        $this->screen->id => ['sort_order' => 3, 'is_required' => false],
        $this->nfc->id => ['sort_order' => 4, 'is_required' => false],
    ]);
    $this->apple = Brand::factory()->create(['name' => 'Apple']);
});

/** A valid single-variant phone. */
function productPayload(array $overrides = []): array
{
    $test = test();

    return array_replace([
        'name' => ['vi' => 'iPhone 16 Pro', 'en' => ''],
        'slug' => ['vi' => '', 'en' => ''],
        'short_description' => ['vi' => 'Mô tả ngắn', 'en' => 'Short'],
        'description' => ['vi' => '<p>Mô tả</p>', 'en' => ''],
        'category_id' => (string) $test->phones->id,
        'brand_id' => (string) $test->apple->id,
        'status' => 'active',
        'is_featured' => '1',
        'track_serial' => '0',
        'warranty_months' => '12',
        'specs' => [$test->chip->id => ['text' => ['vi' => 'A18 Pro', 'en' => '']]],
        'axes' => [],
        'variants' => [['id' => '', 'sku' => 'ip16p', 'price' => '25.990.000', 'compare_at_price' => '', 'cost_price' => '', 'stock' => '5', 'is_active' => '1', 'options' => []]],
        'default_variant' => '0',
    ], $overrides);
}

/** Two variants differing by storage and color. */
function twoVariants(array $overrides = []): array
{
    $test = test();

    return [
        'axes' => [(string) $test->storage->id, (string) $test->color->id],
        'variants' => [
            array_replace(['id' => '', 'sku' => 'IP-128-BLK', 'price' => '20000000', 'compare_at_price' => '22000000', 'cost_price' => '18000000', 'stock' => '3', 'is_active' => '1',
                'options' => [$test->storage->id => (string) $test->gb128->id, $test->color->id => (string) $test->black->id]], $overrides[0] ?? []),
            array_replace(['id' => '', 'sku' => 'IP-256-WHT', 'price' => '23000000', 'compare_at_price' => '', 'cost_price' => '', 'stock' => '0', 'is_active' => '1',
                'options' => [$test->storage->id => (string) $test->gb256->id, $test->color->id => (string) $test->white->id]], $overrides[1] ?? []),
        ],
        'default_variant' => '1',
    ];
}

/** Payload that keeps an existing product as it is (variants kept by id). */
function existingPayload(Product $product, array $overrides = []): array
{
    $product->load('variants.options');
    $axes = $product->variants->flatMap->options->pluck('attribute_id')->unique()->values();

    return productPayload(array_replace([
        'name' => $product->getTranslations('name'),
        'slug' => $product->getTranslations('slug'),
        'category_id' => (string) $product->category_id,
        'track_serial' => $product->track_serial ? '1' : '0',
        'axes' => $axes->map(fn ($id) => (string) $id)->all(),
        'variants' => $product->variants->map(fn (ProductVariant $variant) => [
            'id' => (string) $variant->id, 'sku' => $variant->sku, 'price' => (string) $variant->price,
            'compare_at_price' => (string) $variant->compare_at_price, 'cost_price' => '', 'stock' => (string) $variant->stock,
            'is_active' => $variant->is_active ? '1' : '0',
            'options' => $variant->options->mapWithKeys(fn ($value) => [$value->attribute_id => (string) $value->id])->all(),
        ])->all(),
        'default_variant' => (string) max(0, $product->variants->search(fn ($v) => $v->is_default)),
    ], $overrides));
}

function phoneProduct(array $attributes = []): Product
{
    return Product::factory()->withVariant()->create(['category_id' => test()->phones->id, ...$attributes]);
}

describe('authorization', function () {
    it('redirects guests to the admin login', function () {
        $this->get('/admin/products')->assertRedirect('/admin/login');
        $this->post('/admin/products', productPayload())->assertRedirect('/admin/login');
        expect(Product::count())->toBe(0);
    });

    it('does not let shop customers manage products', function () {
        $this->actingAs(User::factory()->create())->get('/admin/products')->assertRedirect('/admin/login');
    });

    it('forbids staff without the catalog.manage permission', function () {
        $product = phoneProduct();
        $product->delete();
        $active = phoneProduct();
        $this->actingAs(Admin::factory()->create()->assignRole('Customer Support'), 'admin');

        $this->get('/admin/products')->assertForbidden();
        $this->get('/admin/products/create')->assertForbidden();
        $this->post('/admin/products', productPayload())->assertForbidden();
        $this->get("/admin/products/{$active->id}/edit")->assertForbidden();
        $this->put("/admin/products/{$active->id}", productPayload())->assertForbidden();
        $this->delete("/admin/products/{$active->id}")->assertForbidden();
        $this->post("/admin/products/{$product->id}/restore")->assertForbidden();

        expect(Product::count())->toBe(1)->and(Product::onlyTrashed()->count())->toBe(1);
    });

    it('lets staff with catalog.manage open the pages', function () {
        $product = phoneProduct();
        $this->actingAs(catalogStaff(), 'admin');

        $this->get('/admin/products')->assertOk()->assertSee('Products');
        $this->get('/admin/products/create')->assertOk()->assertSee('Add product');
        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('Edit product');
    });
});

describe('listing', function () {
    it('shows the price range, total stock and variant count', function () {
        $product = phoneProduct(['name' => ['vi' => 'Galaxy S25']]);
        $product->variants()->update(['price' => 20_000_000, 'stock' => 2]);
        ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 25_000_000, 'stock' => 3]);

        $response = $this->actingAs(catalogStaff(), 'admin')->get('/admin/products')->assertOk()
            ->assertSee('Galaxy S25')
            ->assertSee('20.000.000 ₫')
            ->assertSee('25.000.000 ₫')
            ->assertSee('2 variants');

        expect((int) $response->viewData('products')->first()->variants_sum_stock)->toBe(5);
    });

    it('finds products by name in either language and by SKU', function () {
        phoneProduct(['name' => ['vi' => 'Điện thoại Galaxy', 'en' => 'Galaxy phone'], 'slug' => ['vi' => 'dien-thoai-galaxy', 'en' => 'galaxy-phone']])->variants()->update(['sku' => 'SS-S25-BLK']);
        phoneProduct(['name' => ['vi' => 'iPhone 16', 'en' => 'iPhone 16']]);
        $this->actingAs(catalogStaff(), 'admin');

        $names = fn (string $query) => $this->get('/admin/products?q='.urlencode($query))->viewData('products')->getCollection()->map->getTranslation('name', 'vi')->all();

        expect($names('galaxy PHONE'))->toBe(['Điện thoại Galaxy'])
            ->and($names('dien thoai'))->toBe(['Điện thoại Galaxy'])
            ->and($names('s25-blk'))->toBe(['Điện thoại Galaxy'])
            ->and($names('nothing'))->toBe([]);
    });

    it('filters by category including subcategories, brand, status and stock', function () {
        $accessories = Category::factory()->create();
        $chargers = Category::factory()->create(['parent_id' => $accessories->id]);
        $charger = Product::factory()->withVariant(stock: 0)->create(['category_id' => $chargers->id, 'name' => ['vi' => 'Sạc'], 'status' => ProductStatus::Draft]);
        $phone = phoneProduct(['name' => ['vi' => 'iPhone'], 'brand_id' => $this->apple->id]);
        $this->actingAs(catalogStaff(), 'admin');

        $names = fn (string $query) => $this->get('/admin/products?'.$query)->viewData('products')->getCollection()->map->getTranslation('name', 'vi')->all();

        expect($names("category={$accessories->id}"))->toBe(['Sạc'])
            ->and($names("brand={$this->apple->id}"))->toBe(['iPhone'])
            ->and($names('status=draft'))->toBe(['Sạc'])
            ->and($names('stock=out'))->toBe(['Sạc'])
            ->and($names('status=active&stock=out'))->toBe([]);
    });

    it('shows only trashed products in the trash', function () {
        phoneProduct(['name' => ['vi' => 'Đang bán']]);
        phoneProduct(['name' => ['vi' => 'Đã xoá']])->delete();
        $this->actingAs(catalogStaff(), 'admin');

        $this->get('/admin/products?status=trashed')->assertOk()->assertSee('Đã xoá')->assertDontSee('Đang bán')->assertSee('Restore');
        $this->get('/admin/products')->assertSee('Đang bán')->assertDontSee('Đã xoá');
    });

    it('paginates', function () {
        Product::factory()->count(ProductController::PER_PAGE + 1)->withVariant()->create(['category_id' => $this->phones->id]);

        $this->actingAs(catalogStaff(), 'admin');
        expect($this->get('/admin/products')->viewData('products'))->toHaveCount(ProductController::PER_PAGE)
            ->and($this->get('/admin/products?page=2')->viewData('products'))->toHaveCount(1);
    });

    it('shows an empty state when nothing matches', function () {
        $this->actingAs(catalogStaff(), 'admin')->get('/admin/products?q=zzz')->assertSee('No products match your search.');
    });
});

describe('creating', function () {
    it('creates a single-variant product with generated slugs and parsed prices', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Product “iPhone 16 Pro” created.');

        $product = Product::sole();
        $variant = $product->variants()->sole();
        expect($product->getTranslation('slug', 'vi'))->toBe('iphone-16-pro')
            ->and($product->getTranslation('slug', 'en'))->toBe('iphone-16-pro')
            ->and($product->status)->toBe(ProductStatus::Active)
            ->and($product->is_featured)->toBeTrue()
            ->and($product->brand_id)->toBe($this->apple->id)
            ->and($variant->sku)->toBe('IP16P')
            ->and($variant->price)->toBe(25_990_000)
            ->and($variant->stock)->toBe(5)
            ->and($variant->is_default)->toBeTrue()
            ->and($variant->options()->count())->toBe(0);
        $this->assertDatabaseHas('product_attribute_values', ['product_id' => $product->id, 'attribute_id' => $this->chip->id]);
    });

    it('creates a product with variants, every spec type and images', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload([
                ...twoVariants(),
                'specs' => [
                    $this->chip->id => ['text' => ['vi' => 'A18 Pro', 'en' => 'A18 Pro chip']],
                    $this->screen->id => ['text' => ['vi' => '6.3']],
                    $this->nfc->id => ['text' => ['vi' => '1']],
                    $this->color->id => ['value_id' => (string) $this->black->id], // an axis: ignored as a product spec
                ],
                'images' => [UploadedFile::fake()->image('front.jpg', 600, 600), UploadedFile::fake()->image('back.png', 600, 600)],
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::with('variants.options', 'attributeValues')->sole();
        [$first, $second] = $product->variants;

        expect($product->variants)->toHaveCount(2)
            ->and($first->options->pluck('id')->sort()->values()->all())->toBe(collect([$this->black->id, $this->gb128->id])->sort()->values()->all())
            ->and($first->compare_at_price)->toBe(22_000_000)
            ->and($first->cost_price)->toBe(18_000_000)
            ->and($second->is_default)->toBeTrue()
            ->and($first->is_default)->toBeFalse()
            ->and($product->attributeValues->pluck('attribute_id')->sort()->values()->all())->toBe([$this->chip->id, $this->screen->id, $this->nfc->id])
            ->and($product->attributeValues->firstWhere('attribute_id', $this->chip->id)->getTranslation('value', 'en'))->toBe('A18 Pro chip')
            ->and($product->attributeValues->firstWhere('attribute_id', $this->screen->id)->getTranslation('value', 'vi'))->toBe('6.3')
            ->and($product->getMedia('images')->pluck('file_name')->all())->toBe(['front.jpg', 'back.png']);
        expect($product->getFirstMedia('images')->hasGeneratedConversion('thumb'))->toBeTrue();
    });

    it('starts serial-tracked variants with no stock', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['track_serial' => '1']))
            ->assertSessionHasNoErrors();

        expect(Product::sole()->track_serial)->toBeTrue()
            ->and(ProductVariant::sole()->stock)->toBe(0);
    });
});

describe('validation', function () {
    it('requires a Vietnamese name, a category and a valid status', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['name' => ['vi' => ''], 'category_id' => '999', 'status' => 'archived']))
            ->assertSessionHasErrors(['name.vi' => 'The name (Vietnamese) field is required.', 'category_id', 'status']);

        expect(Product::count())->toBe(0);
    });

    it('rejects a slug used by another product, even one in the trash', function () {
        phoneProduct(['slug' => ['vi' => 'iphone-16-pro', 'en' => 'iphone-16-pro-en']])->delete();

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload())
            ->assertSessionHasErrors('slug.vi');
    });

    it('needs at least one variant', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['variants' => []]))
            ->assertSessionHasErrors(['variants' => 'Add at least one variant.']);
    });

    it('rejects invalid variant values', function (array $row, string $field) {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['variants' => [array_replace(productPayload()['variants'][0], $row)]]))
            ->assertSessionHasErrors("variants.0.$field");
    })->with([
        'missing SKU' => [['sku' => ''], 'sku'],
        'SKU with spaces' => [['sku' => 'IP 16'], 'sku'],
        'zero price' => [['price' => '0'], 'price'],
        'price is text' => [['price' => 'free'], 'price'],
        'negative stock' => [['stock' => '-1'], 'stock'],
        'compare-at not higher than the price' => [['compare_at_price' => '25990000'], 'compare_at_price'],
    ]);

    it('rejects a SKU already used by another product', function () {
        phoneProduct()->variants()->update(['sku' => 'IP16P']);

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload())
            ->assertSessionHasErrors(['variants.0.sku' => 'This SKU is already used by another variant.']);
    });

    it('rejects the same SKU twice in the form', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(twoVariants([1 => ['sku' => 'ip-128-blk']])))
            ->assertSessionHasErrors(['variants.1.sku' => 'This SKU is used by another row.']);
    });

    it('needs a value of every option for each variant', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(twoVariants([1 => ['options' => [$this->storage->id => (string) $this->gb256->id]]])))
            ->assertSessionHasErrors(['variants.1.options' => 'Choose a color for this variant.']);
    });

    it('rejects an option value of another spec', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(twoVariants([1 => ['options' => [$this->storage->id => (string) $this->black->id, $this->color->id => (string) $this->white->id]]])))
            ->assertSessionHasErrors('variants.1.options');
    });

    it('rejects two variants with the same options', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(twoVariants([1 => ['options' => [$this->storage->id => (string) $this->gb128->id, $this->color->id => (string) $this->black->id]]])))
            ->assertSessionHasErrors(['variants.1.options' => 'Another variant already has these options.']);
    });

    it('needs variant options to sell more than one variant', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload([...twoVariants(), 'axes' => []]))
            ->assertSessionHasErrors('variants');
    });

    it('only allows select specs of the chosen category as variant options', function (string $axis) {
        $other = Attribute::factory()->create(['type' => AttributeType::Select]);
        $axisId = ['text spec' => $this->chip->id, 'spec of another category' => $other->id][$axis];

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['axes' => [(string) $axisId]]))
            ->assertSessionHasErrors(['axes' => 'Variant options must be select specs of the chosen category.']);
    })->with(['text spec', 'spec of another category']);

    it('rejects too many variant options', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['axes' => ['1', '2', '3', '4']]))
            ->assertSessionHasErrors('axes');
    });

    it('requires the required specs and checks spec values', function (string $spec, array $specs, string $message) {
        $id = test()->{$spec}->id;

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['specs' => $specs]))
            ->assertSessionHasErrors(["specs.$id" => $message]);

        expect(Product::count())->toBe(0);
    })->with([
        'missing required chip' => fn () => ['chip', [], 'The Chipset spec is required.'],
        'screen is not a number' => fn () => ['screen', [test()->chip->id => ['text' => ['vi' => 'A18']], test()->screen->id => ['text' => ['vi' => 'six']]], 'The Screen spec must be a number.'],
        'invalid yes/no' => fn () => ['nfc', [test()->chip->id => ['text' => ['vi' => 'A18']], test()->nfc->id => ['text' => ['vi' => 'maybe']]], 'Choose yes or no for NFC.'],
        'option of another spec' => fn () => ['color', [test()->chip->id => ['text' => ['vi' => 'A18']], test()->color->id => ['value_id' => (string) test()->gb128->id]], 'Choose a valid Color.'],
    ]);

    it('needs an active variant for an active product', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['variants' => [array_replace(productPayload()['variants'][0], ['is_active' => '0'])]]))
            ->assertSessionHasErrors(['status' => 'An active product needs at least one active variant.']);

        $this->post('/admin/products', productPayload(['status' => 'draft', 'variants' => [array_replace(productPayload()['variants'][0], ['is_active' => '0'])]]))
            ->assertSessionHasNoErrors();
    });

    it('rejects invalid images and too many images', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/products', productPayload(['images' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]))
            ->assertSessionHasErrors('images.0');
        $this->post('/admin/products', productPayload(['images' => [UploadedFile::fake()->image('big.jpg')->size(5000)]]))
            ->assertSessionHasErrors('images.0');
        $this->post('/admin/products', productPayload(['images' => array_fill(0, 21, UploadedFile::fake()->image('x.jpg'))]))
            ->assertSessionHasErrors('images');

        expect(Product::count())->toBe(0);
    });

    it('keeps the variant rows after a failed submit', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->from('/admin/products/create')
            ->post('/admin/products', productPayload([...twoVariants([1 => ['sku' => '']])]))
            ->assertRedirect('/admin/products/create');

        $state = $this->get('/admin/products/create')->assertOk()->viewData('state');
        expect(collect($state['variants'])->pluck('sku')->all())->toBe(['IP-128-BLK', ''])
            ->and($state['axes'])->toBe([$this->storage->id, $this->color->id]);
    });
});

describe('updating', function () {
    it('updates the product and keeps its own slug', function () {
        $product = phoneProduct(['slug' => ['vi' => 'iphone', 'en' => 'iphone']]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/products/{$product->id}", existingPayload($product, ['name' => ['vi' => 'iPhone mới', 'en' => 'New iPhone'], 'status' => 'inactive']))
            ->assertRedirect("/admin/products/{$product->id}/edit")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Product “iPhone mới” updated.');

        $product->refresh();
        expect($product->getTranslation('name', 'en'))->toBe('New iPhone')
            ->and($product->getTranslation('slug', 'vi'))->toBe('iphone')
            ->and($product->status)->toBe(ProductStatus::Inactive);
    });

    it('adds, edits and removes variants and changes the default', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload(twoVariants()));
        $product = Product::sole();
        [$first, $second] = $product->variants;

        $payload = existingPayload($product);
        $payload['variants'][0]['price'] = '19500000';
        unset($payload['variants'][1]); // remove the 256GB white one
        $payload['variants'][] = ['id' => '', 'sku' => 'IP-256-BLK', 'price' => '24000000', 'stock' => '1', 'is_active' => '1',
            'options' => [$this->storage->id => (string) $this->gb256->id, $this->color->id => (string) $this->black->id]];
        $payload['default_variant'] = '1';

        $this->put("/admin/products/{$product->id}", $payload)->assertSessionHasNoErrors();

        $variants = $product->variants()->get();
        expect($variants->pluck('sku')->all())->toBe(['IP-128-BLK', 'IP-256-BLK'])
            ->and($variants[0]->id)->toBe($first->id)
            ->and($variants[0]->price)->toBe(19_500_000)
            ->and($variants[1]->is_default)->toBeTrue()
            ->and($variants[0]->is_default)->toBeFalse()
            ->and(ProductVariant::find($second->id))->toBeNull();
    });

    it('lets a new variant reuse the SKU of a removed one', function () {
        $product = phoneProduct();
        $sku = $product->variants()->value('sku');

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/products/{$product->id}", productPayload(['variants' => [['id' => '', 'sku' => $sku, 'price' => '1000000', 'stock' => '1', 'is_active' => '1']]]))
            ->assertSessionHasNoErrors();

        expect($product->variants()->sole()->sku)->toBe($sku);
    });

    it('refuses to remove a variant that has IMEIs or orders', function (string $usage) {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload(twoVariants()));
        $product = Product::sole();
        $variant = $product->variants()->where('sku', 'IP-256-WHT')->sole();

        if ($usage === 'IMEI') {
            ProductSerial::factory()->sold()->create(['product_variant_id' => $variant->id]);
        } else {
            $orderId = DB::table('orders')->insertGetId(['code' => 'ORD1', 'payment_method' => 'cod', 'subtotal' => 1, 'total' => 1, 'customer_email' => 'a@b.c',
                'shipping_name' => 'A', 'shipping_phone' => '1', 'shipping_province' => 'HN', 'shipping_ward' => 'W', 'shipping_address_line' => 'L']);
            DB::table('order_items')->insert(['order_id' => $orderId, 'product_variant_id' => $variant->id, 'product_name' => 'x', 'sku' => 'x', 'unit_price' => 1, 'quantity' => 1, 'line_total' => 1]);
        }

        $payload = existingPayload($product);
        $payload['variants'] = array_values(array_filter($payload['variants'], fn ($row) => $row['sku'] !== 'IP-256-WHT'));
        $payload['default_variant'] = '0';

        $this->put("/admin/products/{$product->id}", $payload)
            ->assertSessionHasErrors(['variants' => 'These variants have IMEIs or orders and cannot be removed (deactivate them instead): IP-256-WHT.']);

        expect(ProductVariant::find($variant->id))->not->toBeNull();
    })->with(['IMEI', 'order']);

    it('rejects variant ids of another product', function () {
        $product = phoneProduct();
        $other = phoneProduct();

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/products/{$product->id}", existingPayload($product, ['variants' => [[
                'id' => (string) $other->variants()->value('id'), 'sku' => 'HACK', 'price' => '1000', 'stock' => '1', 'is_active' => '1',
            ]]]))
            ->assertSessionHasErrors('variants');

        expect($other->variants()->value('sku'))->not->toBe('HACK');
    });

    it('drops specs that do not belong to the new category', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload());
        $product = Product::sole();
        $cases = Category::factory()->create();
        $cases->specs()->attach($this->screen->id);

        $this->put("/admin/products/{$product->id}", existingPayload($product, [
            'category_id' => (string) $cases->id,
            'specs' => [$this->chip->id => ['text' => ['vi' => 'A18']], $this->screen->id => ['text' => ['vi' => '6.1']]],
        ]))->assertSessionHasNoErrors();

        expect($product->attributeValues()->pluck('attribute_id')->all())->toBe([$this->screen->id]);
    });

    it('removes and reorders images', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload(['images' => [
            UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg'),
        ]]));
        $product = Product::sole();
        [$a, $b, $c] = $product->getMedia('images');

        $this->put("/admin/products/{$product->id}", existingPayload($product, [
            'remove_images' => [(string) $b->id],
            'image_order' => [(string) $c->id, (string) $a->id],
            'images' => [UploadedFile::fake()->image('d.jpg')],
        ]))->assertSessionHasNoErrors();

        expect($product->fresh()->getMedia('images')->pluck('file_name')->all())->toBe(['c.jpg', 'a.jpg', 'd.jpg']);
    });

    it('rejects image ids of another product', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload(['images' => [UploadedFile::fake()->image('a.jpg')]]));
        $owner = Product::sole();
        $product = phoneProduct();

        $this->put("/admin/products/{$product->id}", existingPayload($product, ['remove_images' => [(string) $owner->getFirstMedia('images')->id]]))
            ->assertSessionHasErrors('images');

        expect($owner->fresh()->getMedia('images'))->toHaveCount(1);
    });

    it('ignores submitted stock for serial-tracked products', function () {
        $product = phoneProduct(['track_serial' => true]);
        $variant = $product->variants()->sole();
        $variant->update(['stock' => 0]);
        ProductSerial::factory()->count(2)->create(['product_variant_id' => $variant->id]);
        ProductSerial::factory()->sold()->create(['product_variant_id' => $variant->id]);

        $payload = existingPayload($product);
        $payload['variants'][0]['stock'] = '99';
        $this->actingAs(catalogStaff(), 'admin')->put("/admin/products/{$product->id}", $payload)->assertSessionHasNoErrors();

        expect($variant->fresh()->stock)->toBe(2);
    });

    it('cannot turn IMEI tracking off while IMEIs are in stock', function () {
        $product = phoneProduct(['track_serial' => true]);
        ProductSerial::factory()->create(['product_variant_id' => $product->variants()->value('id')]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/products/{$product->id}", existingPayload($product, ['track_serial' => '0']))
            ->assertSessionHasErrors(['track_serial' => 'IMEI tracking cannot be turned off while IMEIs are in stock.']);

        expect($product->fresh()->track_serial)->toBeTrue();
    });

    it('turns IMEI tracking on only when stock matches the IMEIs', function () {
        $product = phoneProduct(['track_serial' => false]); // stock 10, no IMEIs
        $this->actingAs(catalogStaff(), 'admin');

        $this->put("/admin/products/{$product->id}", existingPayload($product, ['track_serial' => '1']))
            ->assertSessionHasErrors('track_serial');

        $product->variants()->update(['stock' => 0]);
        $this->put("/admin/products/{$product->id}", existingPayload($product, ['track_serial' => '1']))
            ->assertSessionHasNoErrors();
        expect($product->fresh()->track_serial)->toBeTrue();
    });

    it('cannot edit a product in the trash', function () {
        $product = phoneProduct();
        $product->delete();

        $this->actingAs(catalogStaff(), 'admin');
        $this->get("/admin/products/{$product->id}/edit")->assertNotFound();
        $this->put("/admin/products/{$product->id}", existingPayload($product))->assertNotFound();
    });

    it('returns 404 for a product that does not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')->get('/admin/products/999/edit')->assertNotFound();
    });

    it('has a multi-image picker with previews on the create form', function () {
        $this->actingAs(catalogStaff(), 'admin')->get('/admin/products/create')
            ->assertOk()
            ->assertSee('name="images[]"', false)
            ->assertSee('@change="addImages($event)"', false)
            ->assertSee('accept="image/jpeg,image/png,image/webp"', false);
    });

    it('shows the uploaded thumbnail on the list and the edit form', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload(['images' => [UploadedFile::fake()->image('a.jpg', 800, 800)]]));
        $product = Product::sole();
        $media = $product->getFirstMedia('images');
        $thumb = $media->getUrl('thumb');

        expect(parse_url($thumb, PHP_URL_PATH))->toStartWith('/storage/')
            ->and($media->hasGeneratedConversion('thumb'))->toBeTrue();
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot('thumb'));

        $this->get('/admin/products')->assertOk()->assertSee('src="'.$thumb.'"', false);
        expect($this->get("/admin/products/{$product->id}/edit")->viewData('state')['images'][0]['url'])->toBe($thumb);
    });

    it('shows the current specs, variants and images on the edit form', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/products', productPayload([...twoVariants(), 'images' => [UploadedFile::fake()->image('a.jpg')]]));
        $product = Product::sole();

        $state = $this->get("/admin/products/{$product->id}/edit")->assertOk()->viewData('state');
        expect(collect($state['variants'])->pluck('sku')->all())->toBe(['IP-128-BLK', 'IP-256-WHT'])
            ->and($state['defaultVariant'])->toBe(1)
            ->and(collect($state['axes'])->sort()->values()->all())->toBe(collect([$this->storage->id, $this->color->id])->sort()->values()->all())
            ->and($state['specValues']->{$this->chip->id}['text']['vi'])->toBe('A18 Pro')
            ->and($state['images'])->toHaveCount(1);
    });
});

describe('deleting and restoring', function () {
    it('moves a product to the trash and keeps its variants', function () {
        $product = phoneProduct(['name' => ['vi' => 'iPhone']]);

        $this->actingAs(catalogStaff(), 'admin')
            ->delete("/admin/products/{$product->id}")
            ->assertRedirect('/admin/products')
            ->assertSessionHas('success', 'Product “iPhone” moved to the trash.');

        expect(Product::count())->toBe(0)
            ->and(Product::onlyTrashed()->count())->toBe(1)
            ->and(ProductVariant::where('product_id', $product->id)->count())->toBe(1);
    });

    it('restores a product from the trash', function () {
        $product = phoneProduct();
        $product->delete();

        $this->actingAs(catalogStaff(), 'admin')
            ->post("/admin/products/{$product->id}/restore")
            ->assertRedirect("/admin/products/{$product->id}/edit");

        expect(Product::find($product->id))->not->toBeNull();
    });

    it('cannot restore a product that is not in the trash', function () {
        $product = phoneProduct();

        $this->actingAs(catalogStaff(), 'admin')->post("/admin/products/{$product->id}/restore")->assertNotFound();
    });
});
