<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Enums\SerialStatus;
use App\Enums\WarrantyStatus;
use App\Http\Controllers\Shop\WarrantyController;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductSerial;
use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00'));
    $this->seed(SettingSeeder::class);

    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->product = shopProduct([
        'name' => ['vi' => 'Điện thoại X', 'en' => 'Phone X'], 'slug' => ['vi' => 'dien-thoai-x', 'en' => 'phone-x'],
        'category_id' => $this->phones->id, 'track_serial' => true, 'warranty_months' => 12,
    ], stock: 0);
    $this->variant = $this->product->variants()->first();

    $color = Attribute::factory()->create(['name' => ['vi' => 'Màu sắc', 'en' => 'Color']]);
    $this->variant->options()->attach($color->values()->create(['value' => ['vi' => 'Đen', 'en' => 'Black']])->id);
});

afterEach(fn () => RateLimiter::clear('warranty-lookup:127.0.0.1'));

function warrantySerial(object $test, array $attributes = []): ProductSerial
{
    return $test->variant->serials()->create([
        'serial_number' => '356938035643809',
        'status' => SerialStatus::Sold,
        'sold_at' => Carbon::parse('2026-09-14'),
        'warranty_expires_at' => Carbon::parse('2027-09-14'),
        ...$attributes,
    ]);
}

function warrantyOrderItem(object $test, int $warrantyMonths): OrderItem
{
    $order = Order::create([
        'code' => 'TS-SECRET-001', 'user_id' => User::factory()->create(['name' => 'Nguyễn Bí Mật'])->id,
        'status' => OrderStatus::Completed, 'payment_method' => PaymentMethod::Cod,
        'subtotal' => 1, 'total' => 1, 'customer_email' => 'secret@example.com', 'shipping_name' => 'Nguyễn Bí Mật',
        'shipping_phone' => '0901234567', 'shipping_province' => 'Hà Nội', 'shipping_ward' => 'Phường 1', 'shipping_address_line' => '1 Phố Kín',
    ]);

    return $order->items()->create([
        'product_id' => $test->product->id, 'product_variant_id' => $test->variant->id,
        'product_name' => 'Điện thoại X (lúc mua)', 'variant_name' => 'Đen', 'sku' => 'X-BLK',
        'unit_price' => 1, 'quantity' => 1, 'line_total' => 1, 'warranty_months' => $warrantyMonths,
    ]);
}

describe('form', function () {
    it('shows the lookup form in both languages', function () {
        $this->get('/warranty')->assertOk()
            ->assertSee('<title>Tra cứu bảo hành · ', false)
            ->assertSee('Nhập số IMEI hoặc số serial in trên hộp máy')
            ->assertSee('name="imei"', false)
            ->assertSee('*#06#')
            ->assertDontSee('data-warranty-result', false)
            ->assertDontSee('<meta name="robots"', false);

        $this->get('/en/warranty')->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Warranty lookup')
            ->assertSee('action="'.url('/en/warranty').'"', false);
    });

    it('is linked from the header, the footer and the product page', function () {
        $warrantyLink = 'href="'.url('/warranty').'"';

        $this->get('/')->assertSee('data-nav-warranty', false)->assertSee($warrantyLink, false);
        $this->get('/product/dien-thoai-x')->assertSee('Bảo hành theo IMEI/số serial')->assertSee($warrantyLink, false);
        $this->get('/en')->assertSee('href="'.url('/en/warranty').'"', false);
    });

    it('works for signed-in customers too', function () {
        warrantySerial($this);

        $this->actingAs(User::factory()->create())->get('/warranty?imei=356938035643809')
            ->assertOk()->assertSee('data-warranty-result="active"', false);
    });
});

describe('results', function () {
    it('shows an active warranty with dates and days left', function () {
        warrantySerial($this);

        $response = $this->get('/warranty?imei=356938035643809')->assertOk();

        expect($response->viewData('result'))->toMatchArray([
            'status' => WarrantyStatus::Active,
            'product' => 'Điện thoại X',
            'variant' => 'Đen',
            'months' => 12,
            'daysLeft' => 274,
            'elapsedPercent' => 25,
            'url' => url('/product/dien-thoai-x'),
        ]);
        $response->assertSee('data-warranty-result="active"', false)
            ->assertSee('Còn bảo hành')
            ->assertSeeInOrder(['Ngày mua', '14/09/2026', 'Thời hạn bảo hành', '12 tháng', 'Có hiệu lực đến', '14/09/2027'])
            ->assertSee('Còn 274 ngày')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    });

    it('shows the product in English on /en', function () {
        warrantySerial($this);

        $this->get('/en/warranty?imei=356938035643809')->assertOk()
            ->assertSee('Under warranty')
            ->assertSee('Phone X')
            ->assertSee('Black')
            ->assertSee('href="'.url('/en/product/phone-x').'"', false)
            ->assertSee('274 days left');
    });

    it('shows an expired warranty', function () {
        warrantySerial($this, ['sold_at' => Carbon::parse('2025-09-01'), 'warranty_expires_at' => Carbon::parse('2026-09-01')]);

        $this->get('/warranty?imei=356938035643809')
            ->assertSee('data-warranty-result="expired"', false)
            ->assertSee('Hết bảo hành')
            ->assertSeeInOrder(['Hết hạn ngày', '01/09/2026'])
            ->assertDontSee('data-days-left', false);
    });

    it('ends the warranty at the exact expiry time', function () {
        warrantySerial($this, ['warranty_expires_at' => Carbon::parse('2026-12-14 10:00:01')]);
        $this->get('/warranty?imei=356938035643809')->assertSee('data-warranty-result="active"', false);

        $this->travel(2)->seconds();
        $this->get('/warranty?imei=356938035643809')->assertSee('data-warranty-result="expired"', false);
    });

    it('works out the end date from the months sold with when it is not stored', function () {
        $item = warrantyOrderItem($this, 24);
        warrantySerial($this, ['order_item_id' => $item->id, 'warranty_expires_at' => null]);

        $result = $this->get('/warranty?imei=356938035643809')->viewData('result');

        expect($result['months'])->toBe(24)
            ->and($result['expiresAt']->toDateString())->toBe('2028-09-14')
            ->and($result['status'])->toBe(WarrantyStatus::Active);
    });

    it('falls back to the product warranty when there is no order item', function () {
        warrantySerial($this, ['warranty_expires_at' => null, 'sold_at' => Carbon::parse('2025-11-30')]);

        $result = $this->get('/warranty?imei=356938035643809')->viewData('result');

        expect($result['months'])->toBe(12)
            ->and($result['expiresAt']->toDateString())->toBe('2026-11-30')
            ->and($result['status'])->toBe(WarrantyStatus::Expired);
    });

    it('says when a device was sold without a warranty', function () {
        $this->product->update(['warranty_months' => 0]);
        warrantySerial($this, ['warranty_expires_at' => null]);

        $this->get('/warranty?imei=356938035643809')
            ->assertSee('data-warranty-result="none"', false)
            ->assertSee('Không có bảo hành')
            ->assertSee('Thiết bị này được bán không kèm bảo hành.');
    });

    it('says the warranty is not activated for units the store still has', function (SerialStatus $status) {
        warrantySerial($this, ['status' => $status, 'sold_at' => null, 'warranty_expires_at' => null]);

        $response = $this->get('/warranty?imei=356938035643809')
            ->assertSee('data-warranty-result="not_activated"', false)
            ->assertSee('Chưa kích hoạt bảo hành')
            ->assertSee('Bảo hành được kích hoạt khi thiết bị được giao cho bạn')
            ->assertDontSee('Ngày mua');

        expect($response->viewData('result')['soldAt'])->toBeNull();
    })->with([SerialStatus::InStock, SerialStatus::Reserved, SerialStatus::Defective]);

    it('says the warranty is void for a returned unit', function () {
        warrantySerial($this, ['status' => SerialStatus::Returned]);

        $this->get('/warranty?imei=356938035643809')
            ->assertSee('data-warranty-result="void"', false)
            ->assertSee('Bảo hành không còn hiệu lực')
            ->assertDontSee('14/09/2027');
    });

    it('never shows who bought the device or the order', function () {
        $item = warrantyOrderItem($this, 12);
        warrantySerial($this, ['order_item_id' => $item->id, 'note' => 'Ghi chú nội bộ']);

        $this->get('/warranty?imei=356938035643809')->assertOk()
            ->assertDontSee('TS-SECRET-001')
            ->assertDontSee('Nguyễn Bí Mật')
            ->assertDontSee('secret@example.com')
            ->assertDontSee('0901234567')
            ->assertDontSee('1 Phố Kín')
            ->assertDontSee('Ghi chú nội bộ');
    });

    it('still shows the product of a deleted or hidden product, without a link', function () {
        $item = warrantyOrderItem($this, 12);
        warrantySerial($this, ['order_item_id' => $item->id]);
        $this->product->update(['status' => ProductStatus::Inactive]);

        expect($this->get('/warranty?imei=356938035643809')->viewData('result'))
            ->toMatchArray(['product' => 'Điện thoại X', 'url' => null, 'status' => WarrantyStatus::Active]);

        $this->product->delete();

        expect($this->get('/warranty?imei=356938035643809')->viewData('result'))
            ->toMatchArray(['product' => 'Điện thoại X', 'url' => null]);
    });
});

describe('input', function () {
    it('finds the unit whatever spaces, dashes or letter case are typed', function (string $typed) {
        warrantySerial($this, ['serial_number' => 'C02XG0FDJGH5']);

        $this->get('/warranty?imei='.urlencode($typed))->assertSee('data-warranty-result="active"', false);
    })->with(['C02XG0FDJGH5', 'c02xg0fdjgh5', ' C02X-G0FD-JGH5 ', 'C02 XG0 FDJ GH5']);

    it('keeps what was typed in the box', function () {
        $this->get('/warranty?imei='.urlencode('3569 3803'))->assertSee('value="3569 3803"', false);
    });

    it('says when nothing is found', function () {
        $this->get('/warranty?imei=356938035643809')->assertOk()
            ->assertSee('data-warranty-result="not_found"', false)
            ->assertSee('Không tìm thấy thiết bị')
            ->assertSee('356938035643809')
            ->assertSee('1900 0000')
            ->assertDontSee('data-imei-typo', false);
    });

    it('hints at a typo when an unknown IMEI fails the check digit', function () {
        $this->get('/warranty?imei=356938035643800')
            ->assertSee('data-imei-typo', false)
            ->assertSee('có thể bạn đã gõ nhầm một chữ số');
    });

    it('rejects numbers that cannot be a serial without looking them up', function (string $typed) {
        $this->get('/warranty?imei='.urlencode($typed))->assertOk()
            ->assertSee('data-warranty-error', false)
            ->assertSee('Nhập số IMEI hoặc số serial gồm 5 đến 30 chữ cái và chữ số.')
            ->assertDontSee('data-warranty-result', false);

        expect(RateLimiter::attempts('warranty-lookup:127.0.0.1'))->toBe(0);
    })->with(['1234', str_repeat('9', 31), 'ABC_12345', '<script>alert(1)</script>']);

    it('treats an empty or non-text value as no lookup', function (string $query) {
        $this->get('/warranty?'.$query)->assertOk()->assertDontSee('data-warranty-result', false)->assertDontSee('data-warranty-error', false);
    })->with(['imei=', 'imei=%20%20', 'imei[]=356938035643809']);

    it('shows the validation message in English on /en', function () {
        $this->get('/en/warranty?imei=12')->assertSee('Enter an IMEI or serial number of 5 to 30 letters and digits.');
    });
});

describe('rate limit', function () {
    it('allows a limited number of lookups per minute', function () {
        warrantySerial($this);

        foreach (range(1, WarrantyController::MAX_LOOKUPS_PER_MINUTE) as $i) {
            $this->get('/warranty?imei=356938035643809')->assertOk();
        }

        $this->get('/warranty?imei=356938035643809')
            ->assertStatus(429)
            ->assertSee('Bạn tra cứu quá nhiều lần')
            ->assertDontSee('data-warranty-result', false);

        // The form itself stays available, and lookups work again after a minute.
        $this->get('/warranty')->assertOk();
        $this->travel(61)->seconds();
        $this->get('/warranty?imei=356938035643809')->assertOk()->assertSee('data-warranty-result="active"', false);
    });
});
