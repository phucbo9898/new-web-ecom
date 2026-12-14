<?php

use App\Enums\AttributeType;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\User;

beforeEach(function () {
    $this->phones = Category::factory()->create([
        'name' => ['vi' => 'Điện thoại', 'en' => 'Phones'],
        'slug' => ['vi' => 'dien-thoai', 'en' => 'phones'],
        'meta_title' => ['vi' => 'Điện thoại chính hãng', 'en' => 'Genuine phones'],
        'meta_description' => ['vi' => 'Mô tả điện thoại', 'en' => 'Phones description'],
    ]);
    $this->foldables = Category::factory()->create([
        'parent_id' => $this->phones->id,
        'name' => ['vi' => 'Điện thoại gập', 'en' => 'Foldables'],
        'slug' => ['vi' => 'dien-thoai-gap', 'en' => 'foldables'],
    ]);
    $this->laptops = Category::factory()->create(['slug' => ['vi' => 'laptop', 'en' => 'laptops']]);

    // Filterable select specs of phones: RAM (product spec) and storage (variant option).
    $this->ram = Attribute::factory()->create(['code' => 'ram', 'name' => ['vi' => 'RAM', 'en' => 'RAM'], 'is_filterable' => true]);
    [$this->ram8, $this->ram12, $this->ram16] = $this->ram->values()->createMany([
        ['value' => ['vi' => '8GB']], ['value' => ['vi' => '12GB']], ['value' => ['vi' => '16GB']],
    ])->all();
    $this->storage = Attribute::factory()->create(['code' => 'storage', 'name' => ['vi' => 'Dung lượng', 'en' => 'Storage'], 'is_filterable' => true]);
    [$this->gb256, $this->gb512] = $this->storage->values()->createMany([['value' => ['vi' => '256GB']], ['value' => ['vi' => '512GB']]])->all();
    $this->chip = Attribute::factory()->create(['code' => 'chip', 'name' => ['vi' => 'Chip', 'en' => 'Chip'], 'type' => AttributeType::Text, 'is_filterable' => true]);
    $this->os = Attribute::factory()->create(['code' => 'os', 'name' => ['vi' => 'Hệ điều hành', 'en' => 'OS'], 'is_filterable' => false]);
    $this->os->values()->create(['value' => ['vi' => 'iOS']]);
    $this->phones->specs()->attach([$this->ram->id, $this->storage->id, $this->chip->id, $this->os->id]);

    $this->phoneA = shopProduct(['name' => 'Phone A', 'category_id' => $this->phones->id]);
    $this->phoneA->attributeValues()->create(['attribute_id' => $this->ram->id, 'attribute_value_id' => $this->ram8->id]);
    $this->phoneA->variants()->first()->options()->attach($this->gb256);

    $this->phoneB = shopProduct(['name' => 'Phone B', 'category_id' => $this->phones->id]);
    $this->phoneB->attributeValues()->create(['attribute_id' => $this->ram->id, 'attribute_value_id' => $this->ram12->id]);
    $this->phoneB->variants()->first()->options()->attach($this->gb512);

    $this->fold = shopProduct(['name' => 'Fold X', 'category_id' => $this->foldables->id]);
    $this->fold->attributeValues()->create(['attribute_id' => $this->ram->id, 'attribute_value_id' => $this->ram12->id]);
    $this->fold->variants()->first()->options()->attach($this->gb256);

    shopProduct(['name' => 'Laptop Z', 'category_id' => $this->laptops->id]);
});

it('lists the category products, subcategories included, in Vietnamese', function () {
    $response = $this->get('/category/dien-thoai?sort=newest')
        ->assertOk()
        ->assertSee('<title>Điện thoại chính hãng · ', false)
        ->assertSee('<meta name="description" content="Mô tả điện thoại">', false)
        ->assertSee('href="'.url('/category/dien-thoai-gap').'"', false); // subcategory chip

    expect(listedNames($response))->toEqualCanonicalizing(['Phone A', 'Phone B', 'Fold X']);
});

it('lists only the subcategory products on its page, with breadcrumbs to the parent', function () {
    $response = $this->get('/en/category/foldables')
        ->assertOk()
        ->assertSee('<html lang="en">', false)
        ->assertSeeInOrder(['Home', 'Phones', 'Foldables'])
        ->assertSee('href="'.url('/en/category/phones').'"', false);

    expect(listedNames($response))->toBe(['Fold X']);
});

it('points hreflang and the language switcher at the other language slug, keeping the filters', function () {
    $this->get('/category/dien-thoai?brand[]=apple')
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/category/phones?brand%5B0%5D=apple').'">', false)
        ->assertSee('<link rel="alternate" hreflang="vi" href="'.url('/category/dien-thoai?brand%5B0%5D=apple').'">', false);
});

it('redirects a slug of the other language to this language slug, keeping the query', function () {
    $this->get('/en/category/dien-thoai?sort=newest')->assertRedirect(url('/en/category/phones?sort=newest'))->assertStatus(301);
    $this->get('/category/phones')->assertRedirect(url('/category/dien-thoai'))->assertStatus(301);
});

it('uses the Vietnamese slug when the category has no English one', function () {
    $this->laptops->forgetTranslation('slug', 'en')->save();

    $this->get('/en/category/laptop')->assertOk();
});

it('returns 404 for unknown and hidden categories', function () {
    $this->get('/category/khong-ton-tai')->assertNotFound();

    $this->phones->update(['is_active' => false]);
    $this->get('/category/dien-thoai')->assertNotFound();
    $this->get('/en/category/foldables')->assertNotFound(); // its parent is hidden
});

it('offers the filterable select specs with the values its products use', function () {
    $specs = $this->get('/category/dien-thoai')->assertSee('Dung lượng')->viewData('specs');

    expect($specs->pluck('code')->all())->toBe(['ram', 'storage'])
        ->and($specs->firstWhere('code', 'ram')->values->pluck('id')->all())->toBe([$this->ram8->id, $this->ram12->id]);
});

it('filters by a product spec, any of several values', function () {
    expect(listedNames($this->get("/category/dien-thoai?spec[ram][]={$this->ram8->id}")))->toBe(['Phone A'])
        ->and(listedNames($this->get("/category/dien-thoai?sort=newest&spec[ram][]={$this->ram8->id}&spec[ram][]={$this->ram12->id}")))
        ->toEqualCanonicalizing(['Phone A', 'Phone B', 'Fold X']);
});

it('filters by a variant option, ignoring inactive variants', function () {
    expect(listedNames($this->get("/category/dien-thoai?spec[storage][]={$this->gb512->id}")))->toBe(['Phone B']);

    $this->phoneB->variants()->create(['sku' => 'B-256', 'price' => 1, 'stock' => 1])->options()->attach($this->gb256);
    $this->phoneB->variants()->where('sku', 'B-256')->update(['is_active' => false]);

    expect(listedNames($this->get("/category/dien-thoai?spec[storage][]={$this->gb256->id}&sort=newest")))->toEqualCanonicalizing(['Phone A', 'Fold X']);
});

it('requires every chosen spec to match', function () {
    expect(listedNames($this->get("/category/dien-thoai?spec[ram][]={$this->ram12->id}&spec[storage][]={$this->gb256->id}")))->toBe(['Fold X']);
});

it('ignores spec filters for unknown, non-filterable or mismatched values', function (string $query) {
    expect(listedNames($this->get('/category/dien-thoai?'.str_replace(['{gb512}', '{os}'], [$this->gb512->id, $this->os->values()->first()->id], $query))))
        ->toHaveCount(3);
})->with([
    'unknown attribute' => ['spec[nfc][]=1'],
    'not filterable' => ['spec[os][]={os}'],
    'value of another attribute' => ['spec[ram][]={gb512}'],
    'unknown value' => ['spec[ram][]=999999'],
    'not a number' => ['spec[ram][]=abc'],
]);

it('shows the chosen spec values as removable chips', function () {
    $this->get("/category/dien-thoai?spec[ram][]={$this->ram8->id}")
        ->assertSee('RAM: 8GB')
        ->assertSee('Xóa tất cả');
});

it('can be viewed by guests and signed-in customers', function () {
    $this->get('/category/dien-thoai')->assertOk();
    $this->actingAs(User::factory()->create())->get('/en/category/phones')->assertOk();
});
