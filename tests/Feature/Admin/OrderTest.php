<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SerialStatus;
use App\Enums\WarrantyStatus;
use App\Mail\OrderStatusChanged;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\AdminOrderService;
use App\Services\OrderService;
use App\Services\WarrantyService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([RolePermissionSeeder::class, SettingSeeder::class]);
    Mail::fake();

    // A serial-tracked phone (3 IMEIs in stock) and an accessory counted by stock.
    $this->phone = shopProduct(['name' => 'iPhone 16', 'category_id' => Category::factory()->create()->id, 'track_serial' => true, 'warranty_months' => 12, 'sold_count' => 5], price: 20_000_000, stock: 0);
    $this->phoneVariant = $this->phone->variants()->first();
    foreach (['353918053785826', '353918053785834', '353918053785842'] as $imei) {
        ProductSerial::factory()->for($this->phoneVariant, 'variant')->create(['serial_number' => $imei]);
    }
    $this->phoneVariant->update(['stock' => 3]);

    $this->case = shopProduct(['name' => 'Ốp lưng', 'category_id' => Category::factory()->create()->id, 'warranty_months' => 0], price: 200_000, stock: 10);
    $this->caseVariant = $this->case->variants()->first();

    $this->customer = User::factory()->create(['email' => 'khach@example.com']);
    $this->order = placeOrder($this->customer, [[$this->phoneVariant, 1], [$this->caseVariant, 2]]);
    $this->staff = Admin::factory()->create(['name' => 'Lan CSKH'])->assignRole('Customer Support');
});

function orderUrl(?Order $order = null, string $suffix = ''): string
{
    return '/admin/orders/'.($order ?? test()->order)->code.$suffix;
}

/** PATCH the status form as $this->staff (expected status = the order's current one unless given). */
function moveOrder(string $to, array $data = [], ?Order $order = null)
{
    $order = ($order ?? test()->order)->fresh();

    return test()->actingAs(test()->staff, 'admin')->patch(orderUrl($order, '/status'), $data + [
        'status' => $to, 'expected_status' => $order->status->value, 'notify_customer' => '1',
    ]);
}

function reservedImei(): ProductSerial
{
    return ProductSerial::query()->where('status', SerialStatus::Reserved)->sole();
}

function viewerRole(): Role
{
    return Role::create(['name' => 'Order Viewer', 'guard_name' => 'admin'])->givePermissionTo('orders.view');
}

describe('authorization', function () {
    it('sends guests and shop customers to the admin login', function () {
        $this->get('/admin/orders')->assertRedirect('/admin/login');
        $this->get(orderUrl())->assertRedirect('/admin/login');
        $this->patch(orderUrl(suffix: '/status'), ['status' => 'confirmed', 'expected_status' => 'pending'])->assertRedirect('/admin/login');
        $this->actingAs($this->customer)->get('/admin/orders')->assertRedirect('/admin/login');

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    });

    it('forbids staff without orders.view', function () {
        $catalogOnly = Role::create(['name' => 'Catalog Editor', 'guard_name' => 'admin'])->givePermissionTo('catalog.manage');
        $this->actingAs(Admin::factory()->create()->assignRole($catalogOnly), 'admin');

        $this->get('/admin/orders')->assertForbidden();
        $this->get(orderUrl())->assertForbidden();
        $this->get(orderUrl(suffix: '/invoice'))->assertForbidden();
        $this->patch(orderUrl(suffix: '/status'), ['status' => 'confirmed', 'expected_status' => 'pending'])->assertForbidden();
    });

    it('lets staff with only orders.view look but not change anything', function () {
        $this->actingAs(Admin::factory()->create()->assignRole(viewerRole()), 'admin');
        $serial = reservedImei();

        $this->get('/admin/orders')->assertOk()->assertSee($this->order->code);
        $this->get(orderUrl())->assertOk()->assertDontSee('data-status-actions', false)->assertDontSee('Change IMEI')->assertDontSee('data-edit-shipping', false);
        $this->get(orderUrl(suffix: '/invoice'))->assertOk();

        $this->patch(orderUrl(suffix: '/status'), ['status' => 'confirmed', 'expected_status' => 'pending'])->assertForbidden();
        $this->patch(orderUrl(suffix: '/shipping'), ['recipient_name' => 'X'])->assertForbidden();
        $this->patch(orderUrl(suffix: "/serials/{$serial->id}"), ['serial_number' => '353918053785842'])->assertForbidden();

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending)->and($serial->fresh()->status)->toBe(SerialStatus::Reserved);
    });

    it('lets warehouse and support staff manage orders', function (string $role) {
        $this->staff = Admin::factory()->create()->assignRole($role);

        moveOrder('confirmed')->assertRedirect(orderUrl())->assertSessionHas('success');

        expect($this->order->fresh()->status)->toBe(OrderStatus::Confirmed);
    })->with(['Warehouse Staff', 'Customer Support', 'Super Admin']);
});

describe('the order list', function () {
    beforeEach(fn () => $this->actingAs($this->staff, 'admin'));

    it('lists orders newest first with customer, total, payment and status', function () {
        $guest = Order::factory()->create(['user_id' => null, 'shipping_name' => 'Trần Khách', 'created_at' => now()->addMinute()]);

        $response = $this->get('/admin/orders')->assertOk()
            ->assertSee($this->order->code)->assertSee('Nguyễn Văn A')->assertSee('0901234567')->assertSee('khach@example.com')
            ->assertSee(format_vnd($this->order->total))->assertSee('Unpaid')->assertSee('Cash on delivery')->assertSee('Pending')
            ->assertSee('Trần Khách')->assertSee('Guest');

        expect($response->viewData('orders')->pluck('code')->all())->toBe([$guest->code, $this->order->code])
            ->and($response->viewData('orders')->first()->unitCount())->toBe(0)
            ->and($response->viewData('orders')->last()->unitCount())->toBe(3);
    });

    it('finds orders by code, name, email or phone', function (string $search) {
        $other = Order::factory()->create(['shipping_name' => 'Lê Thị B', 'customer_email' => 'b@example.com', 'shipping_phone' => '0388888888']);

        $codes = $this->get('/admin/orders?q='.urlencode($search === 'CODE' ? strtolower(substr($this->order->code, -6)) : $search))
            ->assertOk()->viewData('orders')->pluck('code')->all();

        expect($codes)->toBe([$this->order->code])->not->toContain($other->code);
    })->with(['code (part, lowercase)' => 'CODE', 'name' => 'văn a', 'email' => 'khach@', 'phone' => '0901 234', 'phone +84' => '+84901234567']);

    it('filters by status with counts on the tabs', function () {
        Order::factory()->status(OrderStatus::Shipping)->count(2)->create();
        Order::factory()->status(OrderStatus::Cancelled)->create();

        $response = $this->get('/admin/orders?status=shipping')->assertOk();

        expect($response->viewData('orders')->total())->toBe(2)
            ->and($response->viewData('counts'))->toEqual(['pending' => 1, 'shipping' => 2, 'cancelled' => 1]);
        $response->assertSee('data-status-tab="shipping"', false);
    });

    it('filters by payment status, payment method and date range', function () {
        $paid = Order::factory()->create(['payment_status' => PaymentStatus::Paid]);
        $vnpay = Order::factory()->create(['payment_method' => PaymentMethod::Vnpay]);
        $old = Order::factory()->create(['created_at' => now()->subDays(10)]);
        $codes = fn (string $query) => $this->get('/admin/orders?'.$query)->viewData('orders')->pluck('code')->all();

        expect($codes('payment=paid'))->toBe([$paid->code])
            ->and($codes('method=vnpay'))->toBe([$vnpay->code])
            ->and($codes('from='.now()->subDays(11)->format('Y-m-d').'&to='.now()->subDays(9)->format('Y-m-d')))->toBe([$old->code])
            // from/to the wrong way round are swapped
            ->and($codes('from='.now()->subDays(9)->format('Y-m-d').'&to='.now()->subDays(11)->format('Y-m-d')))->toBe([$old->code])
            ->and($codes('from='.now()->format('Y-m-d')))->not->toContain($old->code);
    });

    it('ignores filter values it does not understand', function () {
        $response = $this->get('/admin/orders?status=lost&payment=maybe&method=cash&from=2026-13-45&to=yesterday')->assertOk();

        expect($response->viewData('orders')->total())->toBe(1)->and($response->viewData('filtering'))->toBeFalse();
    });

    it('shows a message when nothing matches', function () {
        $this->get('/admin/orders?q=nobody-here')->assertOk()->assertSee('No orders match these filters.');
    });

    it('paginates the list', function () {
        Order::factory()->count(AdminOrderService::PER_PAGE)->create();

        expect($this->get('/admin/orders')->viewData('orders'))->count()->toBe(AdminOrderService::PER_PAGE)
            ->and($this->get('/admin/orders?page=2')->viewData('orders'))->count()->toBe(1);
    });

    it('shows the number of pending orders in the menu and links the dashboard to them', function () {
        Order::factory()->status(OrderStatus::Confirmed)->create();

        $this->get('/admin/orders')->assertSee('data-pending-orders>1<', false);
        $this->get('/admin')->assertSee(route('admin.orders.index', ['status' => 'pending']), false);
    });
});

describe('the order page', function () {
    beforeEach(fn () => $this->actingAs($this->staff, 'admin'));

    it('shows items with IMEIs, totals, customer, shipping, payment and history', function () {
        $this->order->update(['note' => 'Giao giờ hành chính']);

        $this->get(orderUrl())->assertOk()
            ->assertSee($this->order->code)->assertSee('iPhone 16')->assertSee('Ốp lưng')
            ->assertSee(reservedImei()->serial_number)->assertSee('Reserved')->assertSee('12-month warranty')
            ->assertSee(format_vnd(20_400_000))->assertSee('Free')->assertSee('data-order-total>'.format_vnd(20_400_000), false)
            ->assertSee('khach@example.com')->assertSee('Account since')->assertSee('1 order with this email')
            ->assertSee('1 Tràng Tiền, Phường Hoàn Kiếm, TP. Hà Nội')->assertSee('To collect on delivery')
            ->assertSee('Giao giờ hành chính')->assertSee('Order placed');
    });

    it('returns 404 for an unknown order', function () {
        $this->get('/admin/orders/TS000000XXXXXX')->assertNotFound();
    });

    it('offers only the actions the status allows', function (OrderStatus $status, array $actions) {
        $this->order->update(['status' => $status]);
        $response = $this->get(orderUrl())->assertOk();

        foreach (['confirmed', 'shipping', 'completed', 'cancelled', 'refunded'] as $action) {
            in_array($action, $actions, true)
                ? $response->assertSee('data-action="'.$action.'"', false)
                : $response->assertDontSee('data-action="'.$action.'"', false);
        }
    })->with([
        'pending' => [OrderStatus::Pending, ['confirmed', 'cancelled']],
        'confirmed' => [OrderStatus::Confirmed, ['shipping', 'cancelled']],
        'shipping' => [OrderStatus::Shipping, ['completed', 'cancelled']],
        'completed' => [OrderStatus::Completed, ['refunded']],
        'cancelled' => [OrderStatus::Cancelled, []],
        'refunded' => [OrderStatus::Refunded, []],
    ]);
});

describe('moving an order along', function () {
    it('confirms an order, logs who did it with the note and emails the customer in their language', function () {
        $this->order->update(['locale' => 'en']);

        moveOrder('confirmed', ['note' => 'Đã gọi khách lúc 9h'])
            ->assertRedirect(orderUrl())->assertSessionHas('success', "Order {$this->order->code} is now Confirmed. The customer has been emailed.");

        expect($this->order->fresh()->status)->toBe(OrderStatus::Confirmed);
        $history = $this->order->statusHistories()->first();
        expect($history)->from_status->toBe(OrderStatus::Pending)->to_status->toBe(OrderStatus::Confirmed)
            ->changed_by_type->toBe($this->staff->getMorphClass())->changed_by_id->toBe($this->staff->id)->note->toBe('Đã gọi khách lúc 9h');
        $this->get(orderUrl())->assertSee('Lan CSKH (staff)')->assertSee('Đã gọi khách lúc 9h');

        Mail::assertQueued(OrderStatusChanged::class, fn (OrderStatusChanged $mail) => $mail->hasTo('khach@example.com') && $mail->locale === 'en');
    });

    it('does not email the customer when the box is unticked', function () {
        moveOrder('confirmed', ['notify_customer' => '0'])->assertSessionHas('success', "Order {$this->order->code} is now Confirmed.");

        Mail::assertNothingQueued();
    });

    it('sells the reserved IMEIs and starts their warranty when the order ships', function () {
        $this->travelTo(now()->startOfMinute());
        moveOrder('confirmed');
        moveOrder('shipping')->assertSessionHas('success');

        $serial = $this->order->items()->first()->serials()->sole();
        expect($serial)->status->toBe(SerialStatus::Sold)
            ->and($serial->sold_at->equalTo(now()))->toBeTrue()
            ->and($serial->warranty_expires_at->equalTo(now()->addMonthsNoOverflow(12)))->toBeTrue()
            ->and($this->phoneVariant->fresh()->stock)->toBe(2)
            ->and(app(WarrantyService::class)->lookup($serial->serial_number)['status'])->toBe(WarrantyStatus::Active);
    });

    it('marks a COD order paid and counts the products as sold when it is delivered', function () {
        $this->order->update(['status' => OrderStatus::Shipping]);

        moveOrder('completed')->assertSessionHas('success');

        $order = $this->order->fresh();
        expect($order)->status->toBe(OrderStatus::Completed)->payment_status->toBe(PaymentStatus::Paid)
            ->and($order->paid_at)->not->toBeNull()->and($order->completed_at)->not->toBeNull()
            ->and($this->phone->fresh()->sold_count)->toBe(6)
            ->and($this->case->fresh()->sold_count)->toBe($this->case->sold_count + 2);
    });

    it('takes an order from pending to refunded: IMEIs come back as returned, other products back in stock', function () {
        foreach (['confirmed', 'shipping', 'completed'] as $status) {
            moveOrder($status);
        }
        $imei = $this->order->items()->first()->serials()->sole();

        moveOrder('refunded', ['restock' => '1'])->assertSessionHas('success');

        $order = $this->order->fresh();
        expect($order)->status->toBe(OrderStatus::Refunded)->payment_status->toBe(PaymentStatus::Refunded)
            ->and($imei->fresh())->status->toBe(SerialStatus::Returned)->order_item_id->toBe($imei->order_item_id)
            ->and($this->phoneVariant->fresh()->stock)->toBe(2) // returned units wait for the warehouse
            ->and($this->caseVariant->fresh()->stock)->toBe(10)
            ->and($this->phone->fresh()->sold_count)->toBe(5)
            ->and($order->statusHistories()->pluck('to_status')->map->value->all())->toBe(['refunded', 'completed', 'shipping', 'confirmed', 'pending'])
            ->and(app(WarrantyService::class)->lookup($imei->serial_number)['status'])->toBe(WarrantyStatus::Void);
        Mail::assertQueuedCount(4);
    });

    it('keeps the stock as it is when a refund is not restocked', function () {
        $this->order->update(['status' => OrderStatus::Completed]);

        moveOrder('refunded')->assertSessionHas('success');

        expect($this->caseVariant->fresh()->stock)->toBe(8);
    });

    it('cancels at any stage before delivery and puts every unit back in stock', function (array $steps) {
        foreach ($steps as $status) {
            moveOrder($status);
        }

        moveOrder('cancelled', ['reason' => 'unreachable', 'note' => 'Gọi 3 lần không nghe'])->assertSessionHas('success');

        $order = $this->order->fresh();
        expect($order)->status->toBe(OrderStatus::Cancelled)->cancel_reason->toBe('unreachable')
            ->and($order->cancelled_at)->not->toBeNull()
            ->and($order->statusHistories()->first()->note)->toBe('Gọi 3 lần không nghe')
            ->and(ProductSerial::query()->where('status', SerialStatus::InStock)->count())->toBe(3)
            ->and(ProductSerial::query()->whereNotNull('order_item_id')->orWhereNotNull('sold_at')->orWhereNotNull('warranty_expires_at')->count())->toBe(0)
            ->and($this->phoneVariant->fresh()->stock)->toBe(3)
            ->and($this->caseVariant->fresh()->stock)->toBe(10);

        $this->get(orderUrl())->assertSee('data-cancelled', false)->assertSee('We could not reach you to confirm the order');
        $mails = Mail::queued(OrderStatusChanged::class);
        expect($mails)->toHaveCount(count($steps) + 1)->and($mails->last()->locale)->toBe('vi');
        $mails->last()->assertSeeInHtml('Chúng tôi không liên lạc được với bạn để xác nhận đơn hàng');
    })->with([
        'pending' => [[]],
        'confirmed' => [['confirmed']],
        'shipping' => [['confirmed', 'shipping']],
    ]);

    it('stores the staff\'s own words for "other"', function () {
        moveOrder('cancelled', ['reason' => 'other', 'reason_note' => ' Khách đặt trùng đơn ']);

        expect($this->order->fresh()->cancel_reason)->toBe('Khách đặt trùng đơn');
    });

    it('validates the cancellation reason', function (array $data, string $field) {
        moveOrder('cancelled', $data)->assertSessionHasErrors($field);

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    })->with([
        'missing' => [[], 'reason'],
        'a customer reason' => [['reason' => 'changed_mind'], 'reason'],
        'unknown' => [['reason' => 'bored'], 'reason'],
        'other without words' => [['reason' => 'other', 'reason_note' => ' '], 'reason_note'],
        'too long' => [['reason' => 'other', 'reason_note' => str_repeat('a', 256)], 'reason_note'],
    ]);

    it('validates the status form', function (array $data, string $field) {
        $this->actingAs($this->staff, 'admin')->patch(orderUrl(suffix: '/status'), $data)->assertSessionHasErrors($field);

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    })->with([
        'no status' => [['expected_status' => 'pending'], 'status'],
        'unknown status' => [['status' => 'lost', 'expected_status' => 'pending'], 'status'],
        'back to pending' => [['status' => 'pending', 'expected_status' => 'pending'], 'status'],
        'no expected status' => [['status' => 'confirmed'], 'expected_status'],
        'note too long' => [['status' => 'confirmed', 'expected_status' => 'pending', 'note' => str_repeat('a', 501)], 'note'],
    ]);

    it('refuses a move the status does not allow', function (OrderStatus $from, string $to) {
        $this->order->update(['status' => $from]);

        moveOrder($to, ['reason' => 'customer_request'])->assertRedirect(orderUrl())->assertSessionHas('error');

        expect($this->order->fresh()->status)->toBe($from)
            ->and($this->order->statusHistories()->count())->toBe(1);
        Mail::assertNothingQueued();
    })->with([
        'pending → shipping' => [OrderStatus::Pending, 'shipping'],
        'pending → completed' => [OrderStatus::Pending, 'completed'],
        'confirmed → refunded' => [OrderStatus::Confirmed, 'refunded'],
        'completed → cancelled' => [OrderStatus::Completed, 'cancelled'],
        'cancelled → confirmed' => [OrderStatus::Cancelled, 'confirmed'],
        'refunded → completed' => [OrderStatus::Refunded, 'completed'],
    ]);

    it('refuses a change made from an outdated page', function (string $to) {
        app(OrderService::class)->cancel($this->order, $this->customer, 'changed_mind', byCustomer: true);

        moveOrder($to, ['expected_status' => 'pending', 'reason' => 'customer_request'])
            ->assertRedirect(orderUrl())
            ->assertSessionHas('error', "Order {$this->order->code} was changed by someone else and is now Cancelled. Check it and try again.");

        expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and($this->caseVariant->fresh()->stock)->toBe(10); // not restocked twice
    })->with(['confirmed', 'cancelled']);
});

describe('changing the IMEI of a line', function () {
    beforeEach(function () {
        $this->actingAs($this->staff, 'admin');
        $this->reserved = reservedImei();
        $this->spare = ProductSerial::query()->where('status', SerialStatus::InStock)->orderBy('id')->first();
    });

    it('gives the line another in-stock unit and frees the old one', function () {
        $this->get(orderUrl())->assertSee('Change IMEI')->assertSee('<option value="'.$this->spare->serial_number.'">', false);

        $this->patch(orderUrl(suffix: "/serials/{$this->reserved->id}"), ['serial_number' => ' '.chunk_split($this->spare->serial_number, 5, ' ')])
            ->assertRedirect(orderUrl())->assertSessionHas('success', "{$this->reserved->serial_number} replaced by {$this->spare->serial_number}.");

        expect($this->reserved->fresh())->status->toBe(SerialStatus::InStock)->order_item_id->toBeNull()
            ->and($this->spare->fresh())->status->toBe(SerialStatus::Reserved)->order_item_id->toBe($this->reserved->order_item_id)
            ->and($this->phoneVariant->fresh()->stock)->toBe(2);
    });

    it('refuses units that are not in stock or belong to another variant', function (string $case) {
        $number = match ($case) {
            'unknown' => '999999999999999',
            'other variant' => ProductSerial::factory()->create()->serial_number,
            'sold' => tap($this->spare)->update(['status' => SerialStatus::Sold])->serial_number,
            'defective' => tap($this->spare)->update(['status' => SerialStatus::Defective])->serial_number,
        };

        $this->patch(orderUrl(suffix: "/serials/{$this->reserved->id}"), ['serial_number' => $number])
            ->assertRedirect(orderUrl())->assertSessionHas('error');

        expect($this->reserved->fresh()->status)->toBe(SerialStatus::Reserved);
    })->with(['unknown', 'other variant', 'sold', 'defective']);

    it('refuses once the order has shipped', function () {
        moveOrder('confirmed');
        moveOrder('shipping');

        $this->get(orderUrl())->assertDontSee('Change IMEI');
        $this->patch(orderUrl(suffix: "/serials/{$this->reserved->id}"), ['serial_number' => $this->spare->serial_number])
            ->assertSessionHas('error');

        expect($this->spare->fresh()->status)->toBe(SerialStatus::InStock);
    });

    it('refuses an IMEI that is not reserved for this order', function () {
        $other = placeOrder(User::factory()->create(), [[$this->phoneVariant, 1]]);
        $foreign = ProductSerial::query()->where('status', SerialStatus::Reserved)->whereKeyNot($this->reserved->id)->sole();

        $this->patch(orderUrl(suffix: "/serials/{$foreign->id}"), ['serial_number' => $this->spare->serial_number])
            ->assertSessionHas('error');

        expect($foreign->fresh()->order_item_id)->toBe($other->items()->value('id'));
    });

    it('needs a number', function () {
        $this->patch(orderUrl(suffix: "/serials/{$this->reserved->id}"), ['serial_number' => ' '])
            ->assertSessionHasErrorsIn('swap', 'serial_number');
    });
});

describe('correcting the shipping details', function () {
    beforeEach(fn () => $this->actingAs($this->staff, 'admin'));

    $valid = ['recipient_name' => 'Nguyễn Văn B', 'phone' => '+84 912 345 678', 'province' => 'TP. Hồ Chí Minh', 'ward' => 'Phường Sài Gòn', 'address_line' => '5 Lê Duẩn'];

    it('updates the shipping details before the order ships', function () use ($valid) {
        $this->order->update(['status' => OrderStatus::Confirmed]);

        $this->patch(orderUrl(suffix: '/shipping'), $valid)->assertRedirect(orderUrl())->assertSessionHas('success', 'Shipping details updated.');

        expect($this->order->fresh())->shipping_name->toBe('Nguyễn Văn B')->shipping_phone->toBe('0912345678')
            ->shipping_province->toBe('TP. Hồ Chí Minh')->shipping_ward->toBe('Phường Sài Gòn')->shipping_address_line->toBe('5 Lê Duẩn');
    });

    it('validates the fields', function (string $field, mixed $value) use ($valid) {
        $this->patch(orderUrl(suffix: '/shipping'), [$field => $value] + $valid)->assertSessionHasErrors($field);

        expect($this->order->fresh()->shipping_name)->toBe('Nguyễn Văn A');
    })->with([
        ['recipient_name', ''],
        ['phone', '12345'],
        ['province', 'Sao Hoả'],
        ['ward', ''],
        ['address_line', str_repeat('a', 256)],
    ]);

    it('refuses once the order has shipped', function (OrderStatus $status) use ($valid) {
        $this->order->update(['status' => $status]);

        $this->get(orderUrl())->assertDontSee('data-edit-shipping', false);
        $this->patch(orderUrl(suffix: '/shipping'), $valid)->assertSessionHas('error');

        expect($this->order->fresh()->shipping_name)->toBe('Nguyễn Văn A');
    })->with([OrderStatus::Shipping, OrderStatus::Completed, OrderStatus::Cancelled]);
});

describe('the delivery note', function () {
    beforeEach(fn () => $this->actingAs($this->staff, 'admin'));

    it('prints in the order\'s language with IMEIs and the amount to collect', function () {
        $this->get(orderUrl(suffix: '/invoice'))->assertOk()
            ->assertSee('Phiếu giao hàng')->assertSee($this->order->code)->assertSee('Tech Shop')->assertSee('1900 0000')
            ->assertSee('Nguyễn Văn A')->assertSee('iPhone 16')->assertSee(reservedImei()->serial_number)->assertSee('Bảo hành 12 tháng')
            ->assertSee('Số tiền cần thu')->assertSee('data-invoice-collect>', false)
            ->assertSee(format_vnd($this->order->total));
    });

    it('switches language on request and in English orders', function () {
        $this->get(orderUrl(suffix: '/invoice?lang=en'))->assertOk()->assertSee('Delivery note')->assertSee('Amount to collect');

        $this->order->update(['locale' => 'en']);
        $this->get(orderUrl(suffix: '/invoice'))->assertSee('Delivery note');
        $this->get(orderUrl(suffix: '/invoice?lang=fr'))->assertSee('Delivery note');

        // The admin itself stays in English afterwards.
        $this->get('/admin/orders')->assertSee('Pending');
    });

    it('collects nothing once a COD order is paid', function () {
        $this->order->update(['status' => OrderStatus::Shipping]);
        moveOrder('completed');

        $this->get(orderUrl(suffix: '/invoice'))->assertSeeInOrder(['Số tiền cần thu', format_vnd(0)]);
    });
});

describe('status emails', function () {
    it('tells the customer what happened, in their language, with a link to the order', function (string $status, string $locale, array $texts) {
        $this->order->update(['locale' => $locale]);
        $steps = ['confirmed' => ['confirmed'], 'shipping' => ['confirmed', 'shipping'], 'completed' => ['confirmed', 'shipping', 'completed']][$status];
        foreach ($steps as $step) {
            app(OrderService::class)->advance($this->order, OrderStatus::from($step), $this->staff);
        }

        $mail = (new OrderStatusChanged($this->order->fresh()))->locale($locale);
        $mail->assertHasSubject(__($texts[0], ['code' => $this->order->code], $locale));
        foreach (array_slice($texts, 1) as $text) {
            $mail->assertSeeInHtml($text, false);
        }
        $mail->assertSeeInHtml($locale === 'en' ? '/en/account/orders/'.$this->order->code : '/account/orders/'.$this->order->code);
    })->with([
        'confirmed vi' => ['confirmed', 'vi', ['Order :code has been confirmed', 'đang chuẩn bị hàng để giao']],
        'shipping en' => ['shipping', 'en', ['Order :code is on its way', 'Please have', '353918053785826']],
        'completed vi' => ['completed', 'vi', ['Order :code has been delivered', 'Tra cứu bảo hành']],
    ]);

    it('keeps the status it was sent for, even when the order moves on before the queue sends it', function () {
        $confirmed = app(OrderService::class)->advance($this->order, OrderStatus::Confirmed, $this->staff);
        $queued = serialize(new OrderStatusChanged($confirmed));
        app(OrderService::class)->advance($this->order, OrderStatus::Shipping, $this->staff);

        $mail = unserialize($queued)->locale('vi');

        expect($mail->order->status)->toBe(OrderStatus::Shipping);
        $mail->assertHasSubject("Đơn hàng {$this->order->code} đã được xác nhận");
        $mail->assertSeeInHtml('đang chuẩn bị hàng để giao');
        $mail->assertDontSeeInHtml('đang trên đường giao');
    });

    it('sends guests the signed order link, which shows the current status', function () {
        $this->order->update(['user_id' => null]);
        app(OrderService::class)->advance($this->order, OrderStatus::Confirmed, $this->staff);

        $html = (new OrderStatusChanged($this->order->fresh()))->locale('vi')->render();
        preg_match('#href="([^"]*/checkout/complete/[^"]+)"#', $html, $link);

        expect($link)->not->toBeEmpty();
        $this->get(html_entity_decode($link[1]))->assertOk()->assertSee('data-order-status="confirmed"', false)->assertSee('Đã xác nhận');
    });
});

describe('returned IMEIs in the warehouse', function () {
    it('can put a unit returned with a refund back in stock, which frees it from the order', function () {
        $this->order->update(['status' => OrderStatus::Shipping]);
        reservedImei()->update(['status' => SerialStatus::Sold, 'sold_at' => now()]);
        $this->order->update(['status' => OrderStatus::Completed]);
        moveOrder('refunded');
        $returned = ProductSerial::query()->where('status', SerialStatus::Returned)->sole();
        $warehouse = catalogStaff();

        $this->actingAs($warehouse, 'admin')->get("/admin/products/{$this->phone->id}/serials")
            ->assertSee('Back in stock')->assertSee('Mark defective');
        $this->delete("/admin/serials/{$returned->id}")->assertSessionHas('error');

        $this->patch("/admin/serials/{$returned->id}", ['status' => 'in_stock'])->assertSessionHas('success');

        expect($returned->fresh())->status->toBe(SerialStatus::InStock)->order_item_id->toBeNull()->sold_at->toBeNull()->warranty_expires_at->toBeNull()
            ->and($this->phoneVariant->fresh()->stock)->toBe(3);
    });
});
