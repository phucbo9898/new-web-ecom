<?php

use App\Enums\SerialStatus;
use App\Http\Requests\Admin\SerialStoreRequest;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->product = Product::factory()->create(['track_serial' => true, 'name' => ['vi' => 'iPhone 16']]);
    $this->variant = ProductVariant::factory()->create(['product_id' => $this->product->id, 'sku' => 'IP16-128', 'stock' => 0]);
    $this->other = ProductVariant::factory()->create(['product_id' => $this->product->id, 'sku' => 'IP16-256', 'stock' => 0]);
});

function serialUrl(?Product $product = null): string
{
    return '/admin/products/'.($product ?? test()->product)->id.'/serials';
}

/** Units in stock for the variant, keeping its stock in line. */
function stockUnits(ProductVariant $variant, int $count): void
{
    ProductSerial::factory()->count($count)->create(['product_variant_id' => $variant->id]);
    $variant->update(['stock' => $variant->serials()->where('status', SerialStatus::InStock)->count()]);
}

describe('authorization', function () {
    it('redirects guests and shop customers to the admin login', function () {
        $this->get(serialUrl())->assertRedirect('/admin/login');
        $this->post(serialUrl(), ['variant_id' => $this->variant->id, 'serials' => 'SN-0001'])->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get(serialUrl())->assertRedirect('/admin/login');

        expect(ProductSerial::count())->toBe(0);
    });

    it('forbids staff without the inventory.manage permission, even with catalog.manage', function () {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id]);
        $catalogOnly = Role::create(['name' => 'Catalog Editor', 'guard_name' => 'admin'])->givePermissionTo('catalog.manage');
        $this->actingAs(Admin::factory()->create()->assignRole($catalogOnly), 'admin');

        $this->get(serialUrl())->assertForbidden();
        $this->post(serialUrl(), ['variant_id' => $this->variant->id, 'serials' => 'SN-0001'])->assertForbidden();
        $this->patch("/admin/serials/{$serial->id}", ['status' => 'defective'])->assertForbidden();
        $this->delete("/admin/serials/{$serial->id}")->assertForbidden();

        expect(ProductSerial::count())->toBe(1)->and($serial->fresh()->status)->toBe(SerialStatus::InStock);
    });

    it('lets warehouse staff manage IMEIs', function () {
        $this->actingAs(catalogStaff(), 'admin')->get(serialUrl())->assertOk()->assertSee('IMEIs · iPhone 16');
    });
});

describe('the IMEI page', function () {
    it('is not available for products without serial tracking or in the trash', function () {
        $untracked = Product::factory()->withVariant()->create(['track_serial' => false]);
        $this->actingAs(catalogStaff(), 'admin');

        $this->get(serialUrl($untracked))->assertNotFound();
        $this->post(serialUrl($untracked), ['variant_id' => $untracked->variants()->value('id'), 'serials' => 'SN-0001'])->assertNotFound();

        $this->product->delete();
        $this->get(serialUrl())->assertNotFound();
    });

    it('lists units with the stock of each variant', function () {
        stockUnits($this->variant, 2);
        ProductSerial::factory()->sold()->create(['product_variant_id' => $this->variant->id, 'serial_number' => 'SOLD-UNIT-1']);
        ProductSerial::factory()->create(['product_variant_id' => $this->other->id, 'serial_number' => 'DEFECT-1', 'status' => SerialStatus::Defective]);

        $response = $this->actingAs(catalogStaff(), 'admin')->get(serialUrl())->assertOk()
            ->assertSee('SOLD-UNIT-1')
            ->assertSee('2 in stock · 0 reserved · 1 sold')
            ->assertSee('1 defective')
            ->assertSee('Managed by orders');

        expect($response->viewData('serials')->total())->toBe(4);
    });

    it('searches and filters units', function () {
        ProductSerial::factory()->create(['product_variant_id' => $this->variant->id, 'serial_number' => 'ABC-111']);
        ProductSerial::factory()->sold()->create(['product_variant_id' => $this->variant->id, 'serial_number' => 'ABC-222']);
        ProductSerial::factory()->create(['product_variant_id' => $this->other->id, 'serial_number' => 'XYZ-333']);
        $this->actingAs(catalogStaff(), 'admin');

        $numbers = fn (string $query) => $this->get(serialUrl().'?'.$query)->viewData('serials')->getCollection()->pluck('serial_number')->sort()->values()->all();

        expect($numbers('q=abc'))->toBe(['ABC-111', 'ABC-222'])
            ->and($numbers('status=sold'))->toBe(['ABC-222'])
            ->and($numbers("variant={$this->other->id}"))->toBe(['XYZ-333'])
            ->and($numbers('q=abc&status=in_stock'))->toBe(['ABC-111']);
    });

    it('does not show units of other products', function () {
        ProductSerial::factory()->create(['serial_number' => 'OTHER-PRODUCT']);

        $this->actingAs(catalogStaff(), 'admin')->get(serialUrl())->assertDontSee('OTHER-PRODUCT');
    });
});

describe('adding', function () {
    it('adds units in bulk and recounts the stock', function () {
        $this->actingAs(catalogStaff(), 'admin')
            ->post(serialUrl(), ['variant_id' => $this->variant->id, 'serials' => " 490154203237518 \r\n\r\nsn-laptop-01\n356938035643809\n"])
            ->assertRedirect(serialUrl())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '3 IMEIs added to IP16-128.');

        expect($this->variant->serials()->pluck('serial_number')->sort()->values()->all())->toBe(['356938035643809', '490154203237518', 'SN-LAPTOP-01'])
            ->and($this->variant->serials()->where('status', SerialStatus::InStock)->count())->toBe(3)
            ->and($this->variant->fresh()->stock)->toBe(3)
            ->and($this->other->fresh()->stock)->toBe(0);
    });

    it('rejects invalid input and adds nothing', function (string $serials, string $message) {
        ProductSerial::factory()->create(['serial_number' => 'EXISTING-1']);

        $this->actingAs(catalogStaff(), 'admin')
            ->post(serialUrl(), ['variant_id' => $this->variant->id, 'serials' => $serials])
            ->assertSessionHasErrors(['serials' => $message]);

        expect($this->variant->serials()->count())->toBe(0)->and($this->variant->fresh()->stock)->toBe(0);
    })->with([
        'empty' => ['', 'Enter at least one IMEI or serial number.'],
        'only blank lines' => ["  \n \n", 'Enter at least one IMEI or serial number.'],
        'repeated in the input' => ["SN-0001\nsn-0001", 'These numbers are entered more than once: SN-0001.'],
        'already exists' => ["SN-0001\nexisting-1", 'These numbers already exist: EXISTING-1.'],
        'invalid characters' => ["SN 0001\nSN_0002", 'These are not valid serial numbers (4–50 letters, digits or dashes): SN 0001, SN_0002.'],
        'too short' => ['AB1', 'These are not valid serial numbers (4–50 letters, digits or dashes): AB1.'],
        'wrong IMEI check digit' => ["490154203237518\n490154203237517", 'These IMEIs have a wrong check digit (typo?): 490154203237517.'],
    ]);

    it('limits the batch size', function () {
        $lines = collect(range(1, SerialStoreRequest::MAX_LINES + 1))->map(fn ($n) => sprintf('SN-%05d', $n))->implode("\n");

        $this->actingAs(catalogStaff(), 'admin')
            ->post(serialUrl(), ['variant_id' => $this->variant->id, 'serials' => $lines])
            ->assertSessionHasErrors(['serials' => 'Add at most 500 numbers at a time (501 entered).']);
    });

    it('rejects a variant of another product', function () {
        $foreign = ProductVariant::factory()->create();

        $this->actingAs(catalogStaff(), 'admin')
            ->post(serialUrl(), ['variant_id' => $foreign->id, 'serials' => 'SN-0001'])
            ->assertSessionHasErrors(['variant_id' => 'Choose a variant of this product.']);

        expect(ProductSerial::count())->toBe(0);
    });
});

describe('changing status', function () {
    it('marks a unit defective and back in stock, recounting the stock', function () {
        stockUnits($this->variant, 2);
        $serial = $this->variant->serials()->first();
        $this->actingAs(catalogStaff(), 'admin');

        $this->patch("/admin/serials/{$serial->id}", ['status' => 'defective', 'note' => 'Cracked screen'])
            ->assertRedirect(serialUrl())
            ->assertSessionHas('success', "{$serial->serial_number} marked as Defective.");
        expect($serial->fresh()->status)->toBe(SerialStatus::Defective)
            ->and($serial->fresh()->note)->toBe('Cracked screen')
            ->and($this->variant->fresh()->stock)->toBe(1);

        $this->patch("/admin/serials/{$serial->id}", ['status' => 'in_stock']);
        expect($serial->fresh()->status)->toBe(SerialStatus::InStock)->and($this->variant->fresh()->stock)->toBe(2);
    });

    it('puts a returned unit back in stock', function () {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id, 'status' => SerialStatus::Returned]);

        $this->actingAs(catalogStaff(), 'admin')->patch("/admin/serials/{$serial->id}", ['status' => 'in_stock'])->assertSessionHasNoErrors();

        expect($this->variant->fresh()->stock)->toBe(1);
    });

    it('does not change sold or reserved units', function (SerialStatus $status) {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id, 'status' => $status]);

        $this->actingAs(catalogStaff(), 'admin')
            ->from(serialUrl())
            ->patch("/admin/serials/{$serial->id}", ['status' => 'in_stock'])
            ->assertRedirect(serialUrl())
            ->assertSessionHas('error');

        expect($serial->fresh()->status)->toBe($status)->and($this->variant->fresh()->stock)->toBe(0);
    })->with([SerialStatus::Sold, SerialStatus::Reserved]);

    it('only accepts statuses staff may set', function (string $status) {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id]);

        $this->actingAs(catalogStaff(), 'admin')
            ->patch("/admin/serials/{$serial->id}", ['status' => $status])
            ->assertSessionHasErrors('status');

        expect($serial->fresh()->status)->toBe(SerialStatus::InStock);
    })->with(['sold', 'reserved', 'lost', '']);
});

describe('deleting', function () {
    it('deletes a unit in stock and recounts the stock', function () {
        stockUnits($this->variant, 2);
        $serial = $this->variant->serials()->first();

        $this->actingAs(catalogStaff(), 'admin')
            ->delete("/admin/serials/{$serial->id}")
            ->assertRedirect(serialUrl())
            ->assertSessionHas('success', "{$serial->serial_number} deleted.");

        expect(ProductSerial::find($serial->id))->toBeNull()->and($this->variant->fresh()->stock)->toBe(1);
    });

    it('does not delete sold units or units linked to an order', function (string $case) {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id, 'status' => $case === 'sold' ? SerialStatus::Sold : SerialStatus::InStock]);
        if ($case === 'linked') {
            $orderId = DB::table('orders')->insertGetId(['code' => 'ORD1', 'payment_method' => 'cod', 'subtotal' => 1, 'total' => 1, 'customer_email' => 'a@b.c',
                'shipping_name' => 'A', 'shipping_phone' => '1', 'shipping_province' => 'HN', 'shipping_ward' => 'W', 'shipping_address_line' => 'L']);
            $itemId = DB::table('order_items')->insertGetId(['order_id' => $orderId, 'product_variant_id' => $this->variant->id, 'product_name' => 'x', 'sku' => 'x', 'unit_price' => 1, 'quantity' => 1, 'line_total' => 1]);
            $serial->update(['order_item_id' => $itemId]);
        }

        $this->actingAs(catalogStaff(), 'admin')
            ->from(serialUrl())
            ->delete("/admin/serials/{$serial->id}")
            ->assertSessionHas('error');

        expect(ProductSerial::find($serial->id))->not->toBeNull();
    })->with(['sold', 'linked']);

    it('returns 404 for units of products that no longer track IMEIs', function () {
        $serial = ProductSerial::factory()->create(['product_variant_id' => $this->variant->id]);
        $this->product->update(['track_serial' => false]);

        $this->actingAs(catalogStaff(), 'admin')->delete("/admin/serials/{$serial->id}")->assertNotFound();
    });
});

it('links to the IMEI page from the product form only for staff who can manage inventory', function () {
    $this->actingAs(catalogStaff(), 'admin')->get("/admin/products/{$this->product->id}/edit")->assertSee('Manage IMEIs');

    $catalogOnly = Role::create(['name' => 'Catalog Editor', 'guard_name' => 'admin'])->givePermissionTo('catalog.manage');
    $this->actingAs(Admin::factory()->create()->assignRole($catalogOnly), 'admin')
        ->get("/admin/products/{$this->product->id}/edit")->assertOk()->assertDontSee('Manage IMEIs');
});
