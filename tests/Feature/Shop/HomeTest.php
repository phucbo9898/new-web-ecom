<?php

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\User;

beforeEach(function () {
    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
});

it('shows the featured, new and best-selling sections with links to the full lists', function () {
    shopProduct(['name' => 'Featured Phone', 'category_id' => $this->phones->id, 'is_featured' => true]);
    shopProduct(['name' => 'Popular Phone', 'category_id' => $this->phones->id, 'sold_count' => 500]);

    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['Sản phẩm nổi bật', 'Featured Phone', 'Hàng mới về', 'Bán chạy nhất', 'Popular Phone'])
        ->assertSee('href="'.url('/products').'"', false)
        ->assertSee('href="'.url('/products?sort=newest').'"', false)
        ->assertSee('href="'.url('/products?sort=best_selling').'"', false);
});

it('links the visible top-level categories to their pages in both languages', function () {
    $hidden = Category::factory()->create(['name' => ['vi' => 'Ẩn', 'en' => 'Hidden'], 'is_active' => false]);

    $this->get('/')->assertSee('href="'.url('/category/dien-thoai').'"', false)->assertDontSee($hidden->name);
    $this->get('/en')->assertSee('href="'.url('/en/category/phones').'"', false)->assertSee('Phones');
});

it('shows the category menu with subcategories in the header', function () {
    Category::factory()->create(['parent_id' => $this->phones->id, 'name' => ['vi' => 'Điện thoại gập', 'en' => 'Foldables'], 'slug' => ['vi' => 'dien-thoai-gap', 'en' => 'foldables']]);

    $this->get('/en/products')
        ->assertSee('href="'.url('/en/category/phones').'"', false)
        ->assertSee('href="'.url('/en/category/foldables').'"', false)
        ->assertSee('href="'.url('/en/products').'"', false);
});

it('sends the header search to the search page of the current language', function () {
    $this->get('/')->assertSee('action="'.url('/search').'"', false);
    $this->get('/en')->assertSee('action="'.url('/en/search').'"', false);
});

it('hides products that cannot be bought or are not public', function () {
    $category = $this->phones->id;
    shopProduct(['name' => 'Visible Phone', 'category_id' => $category, 'is_featured' => true]);
    shopProduct(['name' => 'Draft Phone', 'category_id' => $category, 'is_featured' => true, 'status' => ProductStatus::Draft]);
    shopProduct(['name' => 'Inactive Phone', 'category_id' => $category, 'is_featured' => true, 'status' => ProductStatus::Inactive]);
    shopProduct(['name' => 'Deleted Phone', 'category_id' => $category, 'is_featured' => true])->delete();
    shopProduct(['name' => 'Hidden Category Phone', 'is_featured' => true, 'category_id' => Category::factory()->create(['is_active' => false])->id]);
    shopProduct(['name' => 'No Variant Phone', 'category_id' => $category, 'is_featured' => true])->variants()->update(['is_active' => false]);

    $this->get('/')
        ->assertSee('Visible Phone')
        ->assertDontSee('Draft Phone')
        ->assertDontSee('Inactive Phone')
        ->assertDontSee('Deleted Phone')
        ->assertDontSee('Hidden Category Phone')
        ->assertDontSee('No Variant Phone');
});

it('shows the discount and an out-of-stock badge on product cards', function () {
    shopProduct(['name' => 'Sale Phone', 'category_id' => $this->phones->id], price: 9_000_000, stock: 0, compareAt: 10_000_000);

    $this->get('/')
        ->assertSee('9.000.000 ₫')
        ->assertSee('10.000.000 ₫')
        ->assertSee('-10%')
        ->assertSee('Hết hàng');
});

it('can be viewed by guests and signed-in customers', function () {
    shopProduct(['category_id' => $this->phones->id]);

    $this->get('/')->assertOk();
    $this->actingAs(User::factory()->create())->get('/en')->assertOk()->assertSee('New arrivals');
});
