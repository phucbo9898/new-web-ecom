<?php

use App\Enums\AttributeType;
use App\Http\Controllers\Admin\AttributeController;
use App\Models\Admin;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

function specPayload(array $overrides = []): array
{
    return array_replace([
        'code' => 'color',
        'name' => ['vi' => 'Màu sắc', 'en' => 'Color'],
        'type' => 'select',
        'unit' => '',
        'is_filterable' => '1',
        'sort_order' => '1',
        'values' => [
            ['id' => '', 'value' => ['vi' => 'Đen', 'en' => 'Black'], 'color_hex' => '#1F2937'],
            ['id' => '', 'value' => ['vi' => 'Trắng', 'en' => ''], 'color_hex' => ''],
        ],
    ], $overrides);
}

/** A select spec with options "Đen" and "Trắng". */
function colorSpec(): Attribute
{
    $spec = Attribute::factory()->create(['code' => 'color', 'name' => ['vi' => 'Màu sắc', 'en' => 'Color'], 'type' => AttributeType::Select]);
    $spec->values()->createMany([
        ['value' => ['vi' => 'Đen', 'en' => 'Black'], 'sort_order' => 0],
        ['value' => ['vi' => 'Trắng', 'en' => 'White'], 'sort_order' => 1],
    ]);

    return $spec->load('values');
}

/** Payload that keeps the spec's existing options as they are. */
function keepValues(Attribute $spec): array
{
    return $spec->values->map(fn (AttributeValue $value) => [
        'id' => (string) $value->id,
        'value' => $value->getTranslations('value'),
        'color_hex' => (string) $value->color_hex,
    ])->all();
}

describe('authorization', function () {
    it('redirects guests to the admin login', function () {
        $this->get('/admin/attributes')->assertRedirect('/admin/login');
        $this->post('/admin/attributes', specPayload())->assertRedirect('/admin/login');
        expect(Attribute::count())->toBe(0);
    });

    it('does not let shop customers manage specs', function () {
        $this->actingAs(User::factory()->create())->get('/admin/attributes')->assertRedirect('/admin/login');
    });

    it('forbids staff without the catalog.manage permission', function () {
        $spec = colorSpec();
        $this->actingAs(Admin::factory()->create()->assignRole('Customer Support'), 'admin');

        $this->get('/admin/attributes')->assertForbidden();
        $this->get('/admin/attributes/create')->assertForbidden();
        $this->post('/admin/attributes', specPayload(['code' => 'new']))->assertForbidden();
        $this->get("/admin/attributes/{$spec->id}/edit")->assertForbidden();
        $this->put("/admin/attributes/{$spec->id}", specPayload())->assertForbidden();
        $this->delete("/admin/attributes/{$spec->id}")->assertForbidden();

        expect(Attribute::count())->toBe(1)->and($spec->values()->count())->toBe(2);
    });

    it('lets staff with catalog.manage open the pages', function () {
        $spec = colorSpec();
        $this->actingAs(catalogStaff(), 'admin');

        $this->get('/admin/attributes')->assertOk()->assertSee('Specifications');
        $this->get('/admin/attributes/create')->assertOk()->assertSee('Add spec');
        $this->get("/admin/attributes/{$spec->id}/edit")->assertOk()->assertSee('Edit spec')->assertSee('Đen');
    });
});

describe('listing', function () {
    it('lists specs in display order with options, category and product counts', function () {
        $ram = Attribute::factory()->create(['name' => ['vi' => 'RAM'], 'sort_order' => 2, 'type' => AttributeType::Select]);
        $color = colorSpec(); // sort_order 0
        $chip = Attribute::factory()->create(['name' => ['vi' => 'Chip xử lý'], 'sort_order' => 1, 'type' => AttributeType::Text]);

        Category::factory()->count(2)->create()->each(fn ($category) => $category->specs()->attach($color));
        // Two products use the color spec: one as a variant option, one twice (variant + product spec).
        $variants = ProductVariant::factory()->count(2)->create();
        $variants[0]->options()->attach($color->values[0]);
        $variants[1]->options()->attach($color->values[1]);
        ProductAttributeValue::create(['product_id' => $variants[1]->product_id, 'attribute_id' => $color->id, 'attribute_value_id' => $color->values[0]->id]);
        ProductAttributeValue::create(['product_id' => $variants[0]->product_id, 'attribute_id' => $chip->id, 'value' => ['vi' => 'A18']]);

        $response = $this->actingAs(catalogStaff(), 'admin')->get('/admin/attributes')->assertOk()
            ->assertSeeInOrder(['Màu sắc', 'Đen', 'Trắng', 'Chip xử lý', 'Free input', 'RAM']);

        $specs = $response->viewData('specs');
        $counts = $response->viewData('productCounts');
        expect($specs->firstWhere('id', $color->id)->categories_count)->toBe(2)
            ->and($counts[$color->id])->toBe(2)
            ->and($counts[$chip->id])->toBe(1)
            ->and($counts->has($ram->id))->toBeFalse();
    });

    it('paginates', function () {
        Attribute::factory()->count(AttributeController::PER_PAGE + 1)->create();

        $this->actingAs(catalogStaff(), 'admin');
        expect($this->get('/admin/attributes')->viewData('specs'))->toHaveCount(AttributeController::PER_PAGE)
            ->and($this->get('/admin/attributes?page=2')->viewData('specs'))->toHaveCount(1);
    });
});

describe('searching', function () {
    beforeEach(function () {
        colorSpec();
        Attribute::factory()->create(['code' => 'screen_size', 'name' => ['vi' => 'Kích thước màn hình', 'en' => 'Screen size'], 'type' => AttributeType::Number, 'is_filterable' => true]);
        Attribute::factory()->create(['code' => 'chip', 'name' => ['vi' => 'Chip xử lý', 'en' => 'Chipset'], 'type' => AttributeType::Text]);
        $this->actingAs(catalogStaff(), 'admin');
    });

    function specCodes($response): array
    {
        return $response->viewData('specs')->pluck('code')->sort()->values()->all();
    }

    it('finds specs by name in either language, ignoring case', function () {
        expect(specCodes($this->get('/admin/attributes?q=MÀN HÌNH')))->toBe(['screen_size'])
            ->and(specCodes($this->get('/admin/attributes?q=chipset')))->toBe(['chip']);
    });

    it('finds specs by code', function () {
        expect(specCodes($this->get('/admin/attributes?q=screen_')))->toBe(['screen_size']);
    });

    it('filters by type and by filter usage', function () {
        expect(specCodes($this->get('/admin/attributes?type=text')))->toBe(['chip'])
            ->and(specCodes($this->get('/admin/attributes?filterable=yes')))->toBe(['screen_size'])
            ->and(specCodes($this->get('/admin/attributes?filterable=no&type=select')))->toBe(['color']);
    });

    it('ignores unknown filter values', function () {
        $response = $this->get('/admin/attributes?type=bogus&filterable=maybe')->assertOk();
        expect($response->viewData('filtering'))->toBeFalse()->and($response->viewData('specs'))->toHaveCount(3);
    });

    it('shows an empty state when nothing matches', function () {
        $this->get('/admin/attributes?q=nothing')->assertOk()->assertSee('No specs match your search.');
    });
});

describe('creating', function () {
    it('creates a select spec with its options in order', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['code' => '  Color ']))
            ->assertRedirect('/admin/attributes')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Spec “Màu sắc” created.');

        $spec = Attribute::sole();
        expect($spec->code)->toBe('color')
            ->and($spec->type)->toBe(AttributeType::Select)
            ->and($spec->is_filterable)->toBeTrue()
            ->and($spec->getTranslation('name', 'en'))->toBe('Color')
            ->and($spec->values->map->getTranslations('value')->all())->toEqual([['vi' => 'Đen', 'en' => 'Black'], ['vi' => 'Trắng']]) // JSON key order is not kept
            ->and($spec->values->pluck('color_hex')->all())->toBe(['#1f2937', null])
            ->and($spec->values->pluck('sort_order')->all())->toBe([0, 1]);
    });

    it('creates a number spec with a unit and ignores submitted options', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['code' => 'screen_size', 'type' => 'number', 'unit' => 'inch']))
            ->assertSessionHasNoErrors();

        $spec = Attribute::sole();
        expect($spec->type)->toBe(AttributeType::Number)->and($spec->unit)->toBe('inch');
        $this->assertDatabaseEmpty('attribute_values');
    });
});

describe('validation', function () {
    it('rejects invalid codes', function (string $code) {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['code' => $code]))
            ->assertSessionHasErrors('code');

        expect(Attribute::count())->toBe(0);
    })->with(['empty' => '', 'starts with a digit' => '5g', 'has spaces' => 'screen size', 'has a dash' => 'screen-size', 'too long' => str_repeat('a', 51)]);

    it('rejects a code that is already used', function () {
        colorSpec();

        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload())
            ->assertSessionHasErrors('code');
    });

    it('requires the Vietnamese name and a valid type', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['name' => ['vi' => '', 'en' => 'Color'], 'type' => 'color-picker']))
            ->assertSessionHasErrors(['name.vi' => 'The name (Vietnamese) field is required.', 'type']);
    });

    it('needs at least one option for a select spec', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['values' => []]))
            ->assertSessionHasErrors(['values' => 'A select spec needs at least one option.']);
    });

    it('rejects an option without a Vietnamese value', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['values' => [['value' => ['vi' => '', 'en' => 'Black']]]]))
            ->assertSessionHasErrors('values.0.value.vi');
    });

    it('rejects duplicate options, ignoring case', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['values' => [
                ['value' => ['vi' => 'Đen', 'en' => 'Black']],
                ['value' => ['vi' => 'ĐEN ', 'en' => 'Dark']],
            ]]))
            ->assertSessionHasErrors(['values.1.value.vi' => 'This option is listed twice.']);

        expect(Attribute::count())->toBe(0);
    });

    it('rejects an invalid color', function (string $color) {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['values' => [['value' => ['vi' => 'Đen'], 'color_hex' => $color]]]))
            ->assertSessionHasErrors('values.0.color_hex');
    })->with(['red', '#fff', '#12345g', '1f2937']);

    it('does not allow text specs as shop filters', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post('/admin/attributes', specPayload(['code' => 'chip', 'type' => 'text', 'is_filterable' => '1']))
            ->assertSessionHasErrors(['is_filterable' => 'Text specs cannot be used as shop filters.']);
    });

    it('rejects option ids that belong to another spec', function () {
        $other = colorSpec();
        $spec = Attribute::factory()->create(['code' => 'ram', 'type' => AttributeType::Select]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['code' => 'ram', 'values' => [
                ['id' => (string) $other->values[0]->id, 'value' => ['vi' => '8GB']],
            ]]))
            ->assertSessionHasErrors('values');

        expect($other->values[0]->fresh()->getTranslation('value', 'vi'))->toBe('Đen');
    });
});

describe('updating', function () {
    it('updates the spec, edits, adds, removes and reorders options', function () {
        $spec = colorSpec();
        [$black, $white] = $spec->values;

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload([
                'name' => ['vi' => 'Màu', 'en' => 'Colour'],
                'values' => [
                    ['id' => '', 'value' => ['vi' => 'Xanh', 'en' => 'Blue'], 'color_hex' => '#2563eb'],
                    ['id' => (string) $black->id, 'value' => ['vi' => 'Đen nhám', 'en' => 'Matte black'], 'color_hex' => '#111111'],
                ],
            ]))
            ->assertRedirect('/admin/attributes')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Spec “Màu” updated.');

        $values = $spec->fresh()->values;
        expect($values->map->getTranslation('value', 'vi')->all())->toBe(['Xanh', 'Đen nhám'])
            ->and($values[1]->id)->toBe($black->id) // edited in place, so variants keep it
            ->and($values[1]->color_hex)->toBe('#111111')
            ->and(AttributeValue::find($white->id))->toBeNull();
    });

    it('keeps its own code without a uniqueness error', function () {
        $spec = colorSpec();

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['values' => keepValues($spec)]))
            ->assertSessionHasNoErrors();
    });

    it('refuses to remove options used by variants or product specs', function (string $usage) {
        $spec = colorSpec();
        [$black, $white] = $spec->values;
        $variant = ProductVariant::factory()->create();
        $usage === 'variant'
            ? $variant->options()->attach($black)
            : ProductAttributeValue::create(['product_id' => $variant->product_id, 'attribute_id' => $spec->id, 'attribute_value_id' => $black->id]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['values' => [
                ['id' => (string) $white->id, 'value' => ['vi' => 'Trắng']],
            ]]))
            ->assertSessionHasErrors(['values' => 'These options are used by products and cannot be removed: Đen.']);

        expect($spec->values()->count())->toBe(2);
    })->with(['variant', 'product spec']);

    it('still allows removing options nobody uses on a spec in use', function () {
        $spec = colorSpec();
        [$black, $white] = $spec->values;
        ProductVariant::factory()->create()->options()->attach($black);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['values' => [
                ['id' => (string) $black->id, 'value' => ['vi' => 'Đen']],
            ]]))
            ->assertSessionHasNoErrors();

        expect($spec->values()->pluck('id')->all())->toBe([$black->id]);
    });

    it('refuses to change the type of a spec that products use', function () {
        $spec = colorSpec();
        ProductVariant::factory()->create()->options()->attach($spec->values[0]);

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['type' => 'text', 'is_filterable' => '0', 'values' => []]))
            ->assertSessionHasErrors(['type' => 'The type cannot change while products use this spec.']);

        expect($spec->fresh()->type)->toBe(AttributeType::Select)->and($spec->values()->count())->toBe(2);
    });

    it('locks the type field on the form of a spec in use', function () {
        $spec = colorSpec();
        ProductVariant::factory()->create()->options()->attach($spec->values[0]);

        $this->actingAs(catalogStaff(), 'admin')
            ->get("/admin/attributes/{$spec->id}/edit")
            ->assertSee('Locked: products use this spec.');
    });

    it('deletes the options when an unused select spec becomes a text spec', function () {
        $spec = colorSpec();

        $this->actingAs(catalogStaff(), 'admin')
            ->put("/admin/attributes/{$spec->id}", specPayload(['type' => 'text', 'is_filterable' => '0', 'values' => []]))
            ->assertSessionHasNoErrors();

        expect($spec->fresh()->type)->toBe(AttributeType::Text);
        $this->assertDatabaseEmpty('attribute_values');
    });

    it('returns 404 for a spec that does not exist', function () {
        $this->actingAs(catalogStaff(), 'admin')->get('/admin/attributes/999/edit')->assertNotFound();
    });
});

describe('deleting', function () {
    it('deletes an unused spec with its options and removes it from categories', function () {
        $spec = colorSpec();
        Category::factory()->create()->specs()->attach($spec);

        $this->actingAs(catalogStaff(), 'admin')
            ->delete("/admin/attributes/{$spec->id}")
            ->assertRedirect('/admin/attributes')
            ->assertSessionHas('success', 'Spec “Màu sắc” deleted.');

        expect(Attribute::count())->toBe(0);
        $this->assertDatabaseEmpty('attribute_values');
        $this->assertDatabaseEmpty('attribute_category');
    });

    it('refuses to delete a spec that products use, even soft-deleted ones', function (string $usage) {
        $spec = colorSpec();
        $variant = ProductVariant::factory()->create();
        match ($usage) {
            'variant option' => $variant->options()->attach($spec->values[0]),
            'product spec' => ProductAttributeValue::create(['product_id' => $variant->product_id, 'attribute_id' => $spec->id, 'value' => ['vi' => 'x']]),
            'soft-deleted product' => [$variant->options()->attach($spec->values[0]), Product::find($variant->product_id)->delete()],
        };

        $this->actingAs(catalogStaff(), 'admin')
            ->from('/admin/attributes')
            ->delete("/admin/attributes/{$spec->id}")
            ->assertRedirect('/admin/attributes')
            ->assertSessionHas('error', 'Cannot delete “Màu sắc”: products still use it.');

        expect(Attribute::whereKey($spec->id)->exists())->toBeTrue()->and($spec->values()->count())->toBe(2);
    })->with(['variant option', 'product spec', 'soft-deleted product']);
});
