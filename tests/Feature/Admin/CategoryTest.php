<?php

use App\Models\Admin;
use App\Models\Attribute;
use App\Models\Category;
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

function categoryPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => ['vi' => 'Điện thoại', 'en' => 'Phones'],
        'slug' => ['vi' => '', 'en' => ''],
        'description' => ['vi' => 'Mô tả', 'en' => ''],
        'parent_id' => '',
        'icon' => '📱',
        'is_active' => '1',
        'sort_order' => '2',
    ], $overrides);
}

describe('authorization', function () {
    it('redirects guests to the admin login', function () {
        $this->get('/admin/categories')->assertRedirect('/admin/login');
        $this->post('/admin/categories', categoryPayload())->assertRedirect('/admin/login');
        expect(Category::count())->toBe(0);
    });

    it('does not let shop customers manage categories', function () {
        $this->actingAs(User::factory()->create())
            ->get('/admin/categories')
            ->assertRedirect('/admin/login');
    });

    it('forbids staff without the catalog.manage permission', function () {
        $category = Category::factory()->create();
        $this->actingAs(Admin::factory()->create()->assignRole('Customer Support'), 'admin');

        $this->get('/admin/categories')->assertForbidden();
        $this->get('/admin/categories/create')->assertForbidden();
        $this->post('/admin/categories', categoryPayload())->assertForbidden();
        $this->get("/admin/categories/{$category->id}/edit")->assertForbidden();
        $this->put("/admin/categories/{$category->id}", categoryPayload())->assertForbidden();
        $this->delete("/admin/categories/{$category->id}")->assertForbidden();

        expect(Category::count())->toBe(1);
    });

    it('lets staff with catalog.manage open the pages', function () {
        $category = Category::factory()->create();
        $this->actingAs(catalogStaff(), 'admin');

        $this->get('/admin/categories')->assertOk()->assertSee('Categories');
        $this->get('/admin/categories/create')->assertOk()->assertSee('Add category');
        $this->get("/admin/categories/{$category->id}/edit")->assertOk()->assertSee('Edit category');
    });
});

describe('listing', function () {
    it('lists categories as a tree with children under their parent', function () {
        $phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại'], 'sort_order' => 1]);
        Category::factory()->create(['name' => ['vi' => 'Laptop'], 'sort_order' => 2]);
        Category::factory()->create(['name' => ['vi' => 'iPhone'], 'parent_id' => $phones->id]);

        $this->actingAs(catalogStaff(), 'admin')
            ->get('/admin/categories')
            ->assertOk()
            ->assertSeeInOrder(['Điện thoại', 'iPhone', 'Laptop']);
    });
});

describe('creating', function () {
    it('creates a category with both translations and generated slugs', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload())
            ->assertRedirect('/admin/categories')
            ->assertSessionHas('success', 'Category “Điện thoại” created.');

        $category = Category::sole();
        expect($category->getTranslation('name', 'vi'))->toBe('Điện thoại')
            ->and($category->getTranslation('name', 'en'))->toBe('Phones')
            ->and($category->getTranslation('slug', 'vi'))->toBe('dien-thoai')
            ->and($category->getTranslation('slug', 'en'))->toBe('phones')
            ->and($category->icon)->toBe('📱')
            ->and($category->is_active)->toBeTrue()
            ->and($category->sort_order)->toBe(2)
            ->and($category->getTranslations('description'))->toBe(['vi' => 'Mô tả']);
    });

    it('normalizes a slug typed by hand', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['slug' => ['vi' => 'Điện Thoại Di Động', 'en' => 'Mobile Phones!']]));

        $category = Category::sole();
        expect($category->getTranslation('slug', 'vi'))->toBe('dien-thoai-di-dong')
            ->and($category->getTranslation('slug', 'en'))->toBe('mobile-phones');
    });

    it('builds the English slug from the Vietnamese name when there is no English name', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['name' => ['en' => '']]))
            ->assertSessionHasNoErrors();

        $category = Category::sole();
        expect($category->getTranslation('name', 'en', false))->toBe('')
            ->and($category->getTranslation('name', 'en'))->toBe('Điện thoại') // falls back to vi
            ->and($category->getTranslation('slug', 'en'))->toBe('dien-thoai');
    });

    it('creates an inactive child category', function () {
        $parent = Category::factory()->create();

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['parent_id' => $parent->id, 'is_active' => '0']));

        $child = Category::where('parent_id', $parent->id)->sole();
        expect($child->is_active)->toBeFalse();
    });

    it('attaches the checked specs with required flag and order', function () {
        $ram = Attribute::factory()->create();
        $chip = Attribute::factory()->create();
        $unused = Attribute::factory()->create();

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['specs' => [
                $ram->id => ['enabled' => '1', 'is_required' => '1', 'sort_order' => '1'],
                $chip->id => ['enabled' => '1', 'sort_order' => '0'],
                $unused->id => ['sort_order' => '5'],
            ]]))
            ->assertSessionHasNoErrors();

        $specs = Category::sole()->specs;
        expect($specs->pluck('id')->all())->toBe([$chip->id, $ram->id])
            ->and((bool) $specs->firstWhere('id', $ram->id)->pivot->is_required)->toBeTrue()
            ->and((bool) $specs->firstWhere('id', $chip->id)->pivot->is_required)->toBeFalse();
    });

    it('stores an uploaded image', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['image' => UploadedFile::fake()->image('phones.jpg', 400, 400)]))
            ->assertSessionHasNoErrors();

        $media = Category::sole()->getFirstMedia('image');
        expect($media)->not->toBeNull()->and($media->file_name)->toBe('phones.jpg');
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
    });
});

describe('validation', function () {
    it('requires the Vietnamese name, with an English message', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['name' => ['vi' => '']]))
            ->assertSessionHasErrors(['name.vi' => 'The name (Vietnamese) field is required.']);

        expect(Category::count())->toBe(0);
    });

    it('rejects a slug already used in the same language', function () {
        Category::factory()->create(['slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload())
            ->assertSessionHasErrors(['slug.vi', 'slug.en']);

        expect(Category::count())->toBe(1);
    });

    it('allows the same slug text in different languages', function () {
        Category::factory()->create(['slug' => ['vi' => 'laptop-vi', 'en' => 'laptop']]);

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['name' => ['vi' => 'Laptop', 'en' => 'Notebook']]))
            ->assertSessionHasNoErrors();

        expect(Category::count())->toBe(2);
    });

    it('rejects a parent that does not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['parent_id' => 999]))
            ->assertSessionHasErrors('parent_id');
    });

    it('rejects invalid images', function (UploadedFile $file) {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['image' => $file]))
            ->assertSessionHasErrors('image');

        expect(Category::count())->toBe(0);
    })->with([
        'not an image' => fn () => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'),
        'larger than 2MB' => fn () => UploadedFile::fake()->image('big.jpg')->size(3000),
    ]);

    it('rejects specs that do not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['specs' => [999 => ['enabled' => '1']]]))
            ->assertSessionHasErrors('specs');
    });

    it('rejects a negative sort order', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/categories', categoryPayload(['sort_order' => '-1']))
            ->assertSessionHasErrors('sort_order');
    });
});

describe('updating', function () {
    it('updates a category and keeps its own slug without a uniqueness error', function () {
        $category = Category::factory()->create(['name' => ['vi' => 'Điện thoại'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/categories/{$category->id}", categoryPayload(['name' => ['en' => 'Smartphones'], 'slug' => ['en' => 'phones']]))
            ->assertRedirect('/admin/categories')
            ->assertSessionHasNoErrors();

        $category->refresh();
        expect($category->getTranslation('name', 'en'))->toBe('Smartphones')
            ->and($category->getTranslation('slug', 'vi'))->toBe('dien-thoai')
            ->and($category->getTranslation('slug', 'en'))->toBe('phones');
    });

    it('cannot become its own parent or a child of its descendant', function () {
        $root = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $root->id]);
        $grandchild = Category::factory()->create(['parent_id' => $child->id]);
        $this->actingAs(catalogStaff(), 'admin');

        foreach ([$root, $child, $grandchild] as $parent) {
            $this->put("/admin/categories/{$root->id}", categoryPayload(['parent_id' => $parent->id]))
                ->assertSessionHasErrors('parent_id');
        }

        expect($root->fresh()->parent_id)->toBeNull();
    });

    it('leaves the category and its descendants out of the parent options', function () {
        $root = Category::factory()->create(['name' => ['vi' => 'Gốc']]);
        Category::factory()->create(['name' => ['vi' => 'Con'], 'parent_id' => $root->id]);
        Category::factory()->create(['name' => ['vi' => 'Khác']]);

        $parents = $this->actingAs(catalogStaff(), 'admin')
            ->get("/admin/categories/{$root->id}/edit")
            ->viewData('parents');

        expect(collect($parents)->map->getTranslation('name', 'vi')->all())->toBe(['Khác']);
    });

    it('moves a category under another parent', function () {
        $phones = Category::factory()->create();
        $accessories = Category::factory()->create();
        $chargers = Category::factory()->create(['parent_id' => $phones->id]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/categories/{$chargers->id}", categoryPayload(['parent_id' => $accessories->id]))
            ->assertSessionHasNoErrors();

        expect($chargers->fresh()->parent_id)->toBe($accessories->id);
    });

    it('syncs specs, detaching the unchecked ones', function () {
        [$ram, $chip] = Attribute::factory()->count(2)->create();
        $category = Category::factory()->create();
        $category->specs()->attach([$ram->id => ['is_required' => true], $chip->id => ['is_required' => false]]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/categories/{$category->id}", categoryPayload(['specs' => [
                $ram->id => ['is_required' => '1'],
                $chip->id => ['enabled' => '1', 'is_required' => '1'],
            ]]));

        $specs = $category->specs()->get();
        expect($specs->pluck('id')->all())->toBe([$chip->id])
            ->and((bool) $specs->first()->pivot->is_required)->toBeTrue();
    });

    it('replaces and removes the image', function () {
        $category = Category::factory()->create();
        $this->actingAs(catalogStaff(), 'admin');

        $this->put("/admin/categories/{$category->id}", categoryPayload(['image' => UploadedFile::fake()->image('old.jpg')]));
        $this->put("/admin/categories/{$category->id}", categoryPayload(['image' => UploadedFile::fake()->image('new.png')]));
        expect($category->fresh()->getMedia('image')->pluck('file_name')->all())->toBe(['new.png']);

        $this->put("/admin/categories/{$category->id}", categoryPayload(['remove_image' => '1']));
        expect($category->fresh()->getMedia('image'))->toBeEmpty();
    });

    it('shows the current image, a preview picker and a remove toggle on the edit form', function () {
        $category = Category::factory()->create();
        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/categories/{$category->id}", categoryPayload(['image' => UploadedFile::fake()->image('phone.jpg')]));
        $url = $category->fresh()->getFirstMediaUrl('image');

        expect(parse_url($url, PHP_URL_PATH))->toStartWith('/storage/');
        $this->get("/admin/categories/{$category->id}/edit")
            ->assertOk()
            ->assertSee('current: '.Js::from($url), false)
            ->assertSee('name="image"', false)
            ->assertSee('name="remove_image"', false)
            ->assertSee('alt="Preview"', false);
    });

    it('returns 404 for a category that does not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->get('/admin/categories/999/edit')
            ->assertNotFound();
    });
});

describe('deleting', function () {
    it('deletes an empty category', function () {
        $category = Category::factory()->create();
        $category->specs()->attach(Attribute::factory()->create());

        $this->actingAs(catalogStaff(), 'admin')
            ->delete("/admin/categories/{$category->id}")
            ->assertRedirect('/admin/categories')
            ->assertSessionHas('success');

        expect(Category::count())->toBe(0);
        $this->assertDatabaseEmpty('attribute_category');
    });

    it('refuses to delete a category that has children', function () {
        $parent = Category::factory()->create();
        Category::factory()->create(['parent_id' => $parent->id]);

        $this->actingAs(catalogStaff(), 'admin')
            ->from('/admin/categories')
            ->delete("/admin/categories/{$parent->id}")
            ->assertRedirect('/admin/categories')
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'still has subcategories'));

        expect(Category::count())->toBe(2);
    });

    it('refuses to delete a category that has products, even soft-deleted ones', function (bool $trashed) {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        if ($trashed) {
            $product->delete();
        }

        $this->actingAs(catalogStaff(), 'admin')
            ->delete("/admin/categories/{$category->id}")
            ->assertSessionHas('error');

        expect(Category::whereKey($category->id)->exists())->toBeTrue();
    })->with(['active product' => false, 'soft-deleted product' => true]);
});

describe('searching', function () {
    beforeEach(function () {
        $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
        $this->accessories = Category::factory()->create(['name' => ['vi' => 'Phụ kiện', 'en' => 'Accessories'], 'slug' => ['vi' => 'phu-kien', 'en' => 'accessories']]);
        $this->headphones = Category::factory()->create(['name' => ['vi' => 'Tai nghe', 'en' => 'Headphones'], 'slug' => ['vi' => 'tai-nghe', 'en' => 'headphones'], 'parent_id' => $this->accessories->id]);
        $this->hidden = Category::factory()->create(['name' => ['vi' => 'Đồng hồ thông minh', 'en' => 'Smartwatches'], 'slug' => ['vi' => 'dong-ho', 'en' => 'smartwatches'], 'is_active' => false]);
        $this->actingAs(catalogStaff(), 'admin');
    });

    function foundNames($response): array
    {
        return collect($response->viewData('categories'))->map->getTranslation('name', 'vi')->sort()->values()->all();
    }

    it('finds categories by Vietnamese name, ignoring case', function () {
        $response = $this->get('/admin/categories?q=ĐIỆN THOẠI')->assertOk();
        expect(foundNames($response))->toBe(['Điện thoại']);
    });

    it('finds categories by English name', function () {
        expect(foundNames($this->get('/admin/categories?q=head')))->toBe(['Tai nghe']);
    });

    it('finds categories when typed without accents', function () {
        expect(foundNames($this->get('/admin/categories?q=dien thoai')))->toBe(['Điện thoại'])
            ->and(foundNames($this->get('/admin/categories?q=phu kien')))->toBe(['Phụ kiện']);
    });

    it('finds categories by slug', function () {
        expect(foundNames($this->get('/admin/categories?q=smartwatches')))->toBe(['Đồng hồ thông minh']);
    });

    it('filters by status', function () {
        expect(foundNames($this->get('/admin/categories?status=inactive')))->toBe(['Đồng hồ thông minh'])
            ->and(foundNames($this->get('/admin/categories?status=active')))->toBe(['Phụ kiện', 'Tai nghe', 'Điện thoại']);
    });

    it('combines the keyword with the status filter', function () {
        expect(foundNames($this->get('/admin/categories?q=o&status=inactive')))->toBe(['Đồng hồ thông minh']);
    });

    it('shows the parent path of a matching child', function () {
        $this->get('/admin/categories?q=tai nghe')
            ->assertSeeInOrder(['Found', '1', 'category', 'Phụ kiện ›', 'Tai nghe']);
    });

    it('shows an empty state when nothing matches', function () {
        $response = $this->get('/admin/categories?q=không-tồn-tại')
            ->assertOk()
            ->assertSee('No categories match your search.')
            ->assertSee('Clear filters');
        expect($response->viewData('categories'))->toBeEmpty();
    });

    it('treats % and _ as plain characters', function () {
        expect($this->get('/admin/categories?q=%25')->viewData('categories'))->toBeEmpty()
            ->and($this->get('/admin/categories?q=_')->viewData('categories'))->toBeEmpty();
    });

    it('shows the full tree for a blank keyword and ignores an unknown status', function () {
        $response = $this->get('/admin/categories?q=%20%20&status=bogus')->assertOk()->assertDontSee('Found');

        expect($response->viewData('filtering'))->toBeFalse()
            ->and($response->viewData('categories'))->toHaveCount(4);
    });

    it('keeps the keyword and status in the filter form', function () {
        $this->get('/admin/categories?q=tai&status=active')
            ->assertSee('value="tai"', false)
            ->assertSee('<option value="active" selected', false);
    });

    it('still forbids staff without the permission when searching', function () {
        $this->actingAs(Admin::factory()->create()->assignRole('Customer Support'), 'admin')
            ->get('/admin/categories?q=dien')
            ->assertForbidden();
    });
});
