<?php

use App\Http\Controllers\Admin\BrandController;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('public');
});

function brandPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'Apple',
        'slug' => '',
        'description' => ['vi' => 'Thương hiệu Mỹ', 'en' => ''],
        'is_active' => '1',
        'sort_order' => '3',
    ], $overrides);
}

describe('authorization', function () {
    it('redirects guests to the admin login', function () {
        $this->get('/admin/brands')->assertRedirect('/admin/login');
        $this->post('/admin/brands', brandPayload())->assertRedirect('/admin/login');
        expect(Brand::count())->toBe(0);
    });

    it('does not let shop customers manage brands', function () {
        $this->actingAs(User::factory()->create())->get('/admin/brands')->assertRedirect('/admin/login');
    });

    it('forbids staff without the catalog.manage permission', function () {
        $brand = Brand::factory()->create();
        $this->actingAs(Admin::factory()->create()->assignRole('Customer Support'), 'admin');

        $this->get('/admin/brands')->assertForbidden();
        $this->get('/admin/brands/create')->assertForbidden();
        $this->post('/admin/brands', brandPayload())->assertForbidden();
        $this->get("/admin/brands/{$brand->id}/edit")->assertForbidden();
        $this->put("/admin/brands/{$brand->id}", brandPayload())->assertForbidden();
        $this->delete("/admin/brands/{$brand->id}")->assertForbidden();

        expect(Brand::count())->toBe(1)->and($brand->fresh()->name)->not->toBe('Apple');
    });

    it('lets staff with catalog.manage open the pages', function () {
        $brand = Brand::factory()->create();
        $this->actingAs(catalogStaff(), 'admin');

        $this->get('/admin/brands')->assertOk()->assertSee('Brands');
        $this->get('/admin/brands/create')->assertOk()->assertSee('Add brand');
        $this->get("/admin/brands/{$brand->id}/edit")->assertOk()->assertSee('Edit brand');
    });
});

describe('listing', function () {
    it('orders brands by display order, then name, with product counts', function () {
        Brand::factory()->create(['name' => 'Sony', 'sort_order' => 1]);
        $apple = Brand::factory()->create(['name' => 'Apple', 'sort_order' => 1]);
        Brand::factory()->create(['name' => 'Anker', 'sort_order' => 2]);
        Product::factory()->count(2)->create(['brand_id' => $apple->id]);

        $response = $this->actingAs(catalogStaff(), 'admin')->get('/admin/brands')->assertOk()
            ->assertSeeInOrder(['Apple', 'Sony', 'Anker']);

        $brands = $response->viewData('brands');
        expect($brands->pluck('name')->take(3)->all())->toBe(['Apple', 'Sony', 'Anker'])
            ->and($brands->firstWhere('name', 'Apple')->products_count)->toBe(2);
    });

    it('paginates and keeps the filters in the page links', function () {
        Brand::factory()->count(BrandController::PER_PAGE + 5)->create(['is_active' => true]);
        $this->actingAs(catalogStaff(), 'admin');

        $first = $this->get('/admin/brands?status=active')->assertOk();
        expect($first->viewData('brands'))->toHaveCount(BrandController::PER_PAGE);
        $first->assertSee('status=active&amp;page=2', false);

        expect($this->get('/admin/brands?status=active&page=2')->viewData('brands'))->toHaveCount(5);
    });
});

describe('searching', function () {
    beforeEach(function () {
        Brand::factory()->create(['name' => 'Samsung', 'slug' => 'samsung']);
        Brand::factory()->create(['name' => 'Sony', 'slug' => 'sony', 'is_active' => false]);
        Brand::factory()->create(['name' => 'Xiaomi', 'slug' => 'xiaomi-mi']);
        $this->actingAs(catalogStaff(), 'admin');
    });

    function brandNames($response): array
    {
        return $response->viewData('brands')->pluck('name')->sort()->values()->all();
    }

    it('finds brands by name, ignoring case', function () {
        expect(brandNames($this->get('/admin/brands?q=SAMS')))->toBe(['Samsung']);
    });

    it('finds brands by slug', function () {
        expect(brandNames($this->get('/admin/brands?q=xiaomi-mi')))->toBe(['Xiaomi']);
    });

    it('filters by status and combines it with the keyword', function () {
        expect(brandNames($this->get('/admin/brands?status=inactive')))->toBe(['Sony'])
            ->and(brandNames($this->get('/admin/brands?q=s&status=active')))->toBe(['Samsung']);
    });

    it('shows an empty state when nothing matches', function () {
        $this->get('/admin/brands?q=nokia')->assertOk()
            ->assertSee('No brands match your search.')
            ->assertSee('Clear filters');
    });

    it('treats % as a plain character', function () {
        expect($this->get('/admin/brands?q=%25')->viewData('brands'))->toHaveCount(0);
    });

    it('keeps the keyword and status in the filter form', function () {
        $this->get('/admin/brands?q=sam&status=active')
            ->assertSee('value="sam"', false)
            ->assertSee('<option value="active" selected', false)
            ->assertSee('Found');
    });
});

describe('creating', function () {
    it('creates a brand with a generated slug', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload())
            ->assertRedirect('/admin/brands')
            ->assertSessionHas('success', 'Brand “Apple” created.');

        $brand = Brand::sole();
        expect($brand->name)->toBe('Apple')
            ->and($brand->slug)->toBe('apple')
            ->and($brand->is_active)->toBeTrue()
            ->and($brand->sort_order)->toBe(3)
            ->and($brand->getTranslations('description'))->toBe(['vi' => 'Thương hiệu Mỹ']);
    });

    it('normalizes a slug typed by hand', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['name' => 'Điện Quang', 'slug' => 'Điện Quang VN']));

        expect(Brand::sole()->slug)->toBe('dien-quang-vn');
    });

    it('creates a hidden brand', function () {
        $this->actingAs(catalogStaff(), 'admin')->post('/admin/brands', brandPayload(['is_active' => '0']));

        expect(Brand::sole()->is_active)->toBeFalse();
    });

    it('stores an uploaded logo', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['logo' => UploadedFile::fake()->image('apple.png', 200, 200)]))
            ->assertSessionHasNoErrors();

        $media = Brand::sole()->getFirstMedia('logo');
        expect($media->file_name)->toBe('apple.png');
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
    });
});

describe('validation', function () {
    it('requires the name, with an English message', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['name' => '']))
            ->assertSessionHasErrors(['name' => 'The name field is required.']);

        expect(Brand::count())->toBe(0);
    });

    it('rejects a slug that is already used', function () {
        Brand::factory()->create(['name' => 'Apple Inc', 'slug' => 'apple']);

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload())
            ->assertSessionHasErrors('slug');

        expect(Brand::count())->toBe(1);
    });

    it('rejects invalid logos', function (UploadedFile $file) {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['logo' => $file]))
            ->assertSessionHasErrors('logo');

        expect(Brand::count())->toBe(0);
    })->with([
        'not an image' => fn () => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
        'SVG' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        'larger than 2MB' => fn () => UploadedFile::fake()->image('big.png')->size(3000),
    ]);

    it('rejects a negative sort order', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['sort_order' => '-1']))
            ->assertSessionHasErrors('sort_order');
    });
});

describe('updating', function () {
    it('updates a brand and keeps its own slug without a uniqueness error', function () {
        $brand = Brand::factory()->create(['name' => 'Apple', 'slug' => 'apple']);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/brands/{$brand->id}", brandPayload(['slug' => 'apple', 'description' => ['en' => 'American brand'], 'is_active' => '0']))
            ->assertRedirect('/admin/brands')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Brand “Apple” updated.');

        $brand->refresh();
        expect($brand->slug)->toBe('apple')
            ->and($brand->is_active)->toBeFalse()
            ->and($brand->getTranslation('description', 'en'))->toBe('American brand');
    });

    it('replaces and removes the logo', function () {
        $brand = Brand::factory()->create();
        $this->actingAs(catalogStaff(), 'admin');

        $this->put("/admin/brands/{$brand->id}", brandPayload(['logo' => UploadedFile::fake()->image('old.png')]));
        $this->put("/admin/brands/{$brand->id}", brandPayload(['logo' => UploadedFile::fake()->image('new.webp')]));
        expect($brand->fresh()->getMedia('logo')->pluck('file_name')->all())->toBe(['new.webp']);

        $this->put("/admin/brands/{$brand->id}", brandPayload(['remove_logo' => '1']));
        expect($brand->fresh()->getMedia('logo'))->toBeEmpty();
    });

    it('shows the current logo, a preview picker and a remove toggle on the edit form', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['logo' => UploadedFile::fake()->image('apple.png')]));
        $brand = Brand::sole();
        $url = $brand->getFirstMediaUrl('logo');

        expect(parse_url($url, PHP_URL_PATH))->toStartWith('/storage/');
        $this->get("/admin/brands/{$brand->id}/edit")
            ->assertOk()
            ->assertSee('current: '.Js::from($url), false)
            ->assertSee('name="logo"', false)
            ->assertSee('name="remove_logo"', false)
            ->assertSee('alt="Preview"', false);
    });

    it('returns 404 for a brand that does not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')->get('/admin/brands/999/edit')->assertNotFound();
    });
});

describe('deleting', function () {
    it('deletes a brand without products, together with its logo', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/brands', brandPayload(['logo' => UploadedFile::fake()->image('apple.png')]));
        $brand = Brand::sole();
        $path = $brand->getFirstMedia('logo')->getPathRelativeToRoot();

        $this->delete("/admin/brands/{$brand->id}")
            ->assertRedirect('/admin/brands')
            ->assertSessionHas('success', 'Brand “Apple” deleted.');

        expect(Brand::count())->toBe(0);
        $this->assertDatabaseEmpty('media');
        Storage::disk('public')->assertMissing($path);
    });

    it('refuses to delete a brand that has products, even soft-deleted ones', function (bool $trashed) {
        $brand = Brand::factory()->create();
        $product = Product::factory()->create(['brand_id' => $brand->id]);
        if ($trashed) {
            $product->delete();
        }

        $this->actingAs(catalogStaff(), 'admin')
            ->from('/admin/brands')
            ->delete("/admin/brands/{$brand->id}")
            ->assertRedirect('/admin/brands')
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'still has products'));

        expect(Brand::whereKey($brand->id)->exists())->toBeTrue()
            ->and($product->fresh()->brand_id)->toBe($brand->id);
    })->with(['active product' => false, 'soft-deleted product' => true]);
});
