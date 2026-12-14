<?php

use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\SerialStatus;
use App\Mail\OrderStatusChanged;
use App\Models\Admin;
use App\Models\Attribute;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\CartService;
use App\Services\CustomerOrderService;
use App\Services\OrderService;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(SettingSeeder::class);

    $this->phones = Category::factory()->create();
    $this->product = shopProduct([
        'name' => ['vi' => 'Điện thoại X', 'en' => 'Phone X'], 'slug' => ['vi' => 'dien-thoai-x', 'en' => 'phone-x'],
        'category_id' => $this->phones->id, 'warranty_months' => 12,
    ], price: 2_000_000, stock: 5);
    $this->variant = $this->product->variants()->first();
    $color = Attribute::factory()->create(['name' => ['vi' => 'Màu sắc', 'en' => 'Color']]);
    $this->variant->options()->attach($color->values()->create(['value' => ['vi' => 'Đen', 'en' => 'Black']])->id);

    $this->cheap = shopProduct(['name' => 'Ốp lưng', 'category_id' => Category::factory()->create()->id], price: 150_000, stock: 50);
    $this->cheapVariant = $this->cheap->variants()->first();

    $this->customer = User::factory()->create();
});

/** variant id => quantity in the customer's cart */
function customerCart(User $user): array
{
    return Cart::query()->where('user_id', $user->id)->sole()->items()->pluck('quantity', 'product_variant_id')->all();
}

describe('order history', function () {
    it('sends guests to the login page', function (string $url, string $login) {
        $this->get($url)->assertRedirect($login);
    })->with([
        'vi' => ['/account/orders', '/login'],
        'en' => ['/en/account/orders', '/en/login'],
        'vi detail' => ['/account/orders/TS000000AAAAAA', '/login'],
    ]);

    it('lists only the customer\'s own orders, newest first', function () {
        $old = placeOrder($this->customer, [[$this->variant, 1]]);
        $new = placeOrder($this->customer, [[$this->cheapVariant, 2], [$this->variant, 1]]);
        $foreign = Order::factory()->create();

        $response = $this->actingAs($this->customer)->get('/account/orders')->assertOk()
            ->assertSee($new->code)->assertSee($old->code)->assertDontSee($foreign->code)
            ->assertSee('Điện thoại X')->assertSee('và 1 sản phẩm khác')->assertSee('3 sản phẩm')
            ->assertSee(format_vnd($new->total))->assertSee('Chờ xác nhận');

        expect($response->viewData('orders')->pluck('code')->all())->toBe([$new->code, $old->code]);
    });

    it('shows an empty state without orders', function () {
        $this->actingAs($this->customer)->get('/account/orders')->assertOk()
            ->assertSee('data-orders-empty', false)->assertSee('Bạn chưa có đơn hàng nào.');
    });

    it('filters by status and counts each status', function () {
        $pending = Order::factory()->for($this->customer)->create();
        $cancelled = Order::factory()->for($this->customer)->status(OrderStatus::Cancelled)->create();

        $response = $this->actingAs($this->customer)->get('/account/orders?status=cancelled')->assertOk()
            ->assertSee($cancelled->code)->assertDontSee($pending->code);
        expect($response->viewData('counts'))->toEqual(['pending' => 1, 'cancelled' => 1]);
    });

    it('ignores an unknown status filter', function () {
        $order = Order::factory()->for($this->customer)->create();

        $this->actingAs($this->customer)->get('/account/orders?status=lost')->assertOk()->assertSee($order->code);
    });

    it('paginates the orders', function () {
        Order::factory()->for($this->customer)->count(CustomerOrderService::PER_PAGE + 2)->create();

        $this->actingAs($this->customer);
        expect($this->get('/account/orders')->viewData('orders'))->toHaveCount(CustomerOrderService::PER_PAGE)
            ->and($this->get('/account/orders?page=2')->viewData('orders'))->toHaveCount(2);
    });

    it('is shown in English under /en', function () {
        placeOrder($this->customer, [[$this->variant, 1]]);

        $this->actingAs($this->customer)->get('/en/account/orders')->assertOk()
            ->assertSee('My orders')->assertSee('Pending')->assertSee('href="'.url('/en/account/orders/'), false);
    });

    it('links the account menu, the header menu and the dashboard to the orders', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);

        $this->actingAs($this->customer)->get('/account')->assertOk()
            ->assertSee('href="'.url('/account/orders').'"', false)->assertSee('data-dashboard-orders', false)->assertSee($order->code);
    });
});

describe('order details', function () {
    it('shows the customer\'s order with items, address, payment and progress', function () {
        $order = placeOrder($this->customer, [[$this->variant, 2]]);

        $this->actingAs($this->customer)->get('/account/orders/'.$order->code)->assertOk()
            ->assertSee($order->code)->assertSee('Điện thoại X')->assertSee('Đen')->assertSee('2 × 2.000.000 ₫')
            ->assertSee('Bảo hành 12 tháng')
            ->assertSee('1 Tràng Tiền, Phường Hoàn Kiếm, TP. Hà Nội')->assertSee('Thanh toán khi nhận hàng (COD)')
            ->assertSee('Chưa thanh toán')->assertSee(format_vnd($order->total))
            ->assertSee('data-order-timeline', false)->assertSee('data-cancel-order', false)->assertSee('data-reorder', false)
            ->assertSee('href="'.url('/product/dien-thoai-x?variant='.$this->variant->id).'"', false);
    });

    it('marks the steps the order has reached', function () {
        $order = Order::factory()->for($this->customer)->status(OrderStatus::Shipping)->create();

        $html = $this->actingAs($this->customer)->get('/account/orders/'.$order->code)->assertOk()->getContent();

        expect(substr_count($html, 'data-step-done'))->toBe(3);
    });

    it('does not offer to cancel an order that is no longer pending', function (OrderStatus $status) {
        $order = Order::factory()->for($this->customer)->status($status)->create();

        $this->actingAs($this->customer)->get('/account/orders/'.$order->code)->assertOk()->assertDontSee('data-cancel-order', false);
    })->with([OrderStatus::Confirmed, OrderStatus::Shipping, OrderStatus::Completed, OrderStatus::Cancelled]);

    it('does not link products that are no longer shown', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);
        $this->product->update(['status' => ProductStatus::Inactive]);

        $this->actingAs($this->customer)->get('/account/orders/'.$order->code)->assertOk()
            ->assertSee('Điện thoại X')->assertDontSee('/product/dien-thoai-x', false);
    });

    it('answers 404 for another customer\'s order or an unknown code', function () {
        $foreign = placeOrder(User::factory()->create(), [[$this->variant, 1]]);

        $this->actingAs($this->customer)->get('/account/orders/'.$foreign->code)->assertNotFound();
        $this->get('/account/orders/TS000000AAAAAA')->assertNotFound();
    });

    it('is shown in English under /en with the snapshot names', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);

        $this->actingAs($this->customer)->get('/en/account/orders/'.$order->code)->assertOk()
            ->assertSee('Cash on delivery')->assertSee('Buy again')->assertSee('Điện thoại X');
    });

    it('links the thank-you page to the order details for its customer', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);

        $this->actingAs($this->customer)->get('/checkout/complete/'.$order->code)->assertOk()
            ->assertSee('href="'.url('/account/orders/'.$order->code).'"', false);
    });
});

describe('cancelling', function () {
    beforeEach(function () {
        $this->order = placeOrder($this->customer, [[$this->variant, 2], [$this->cheapVariant, 3]]);
        $this->actingAs($this->customer);
    });

    it('cancels a pending order with the reason and logs it', function () {
        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])
            ->assertRedirect('/account/orders/'.$this->order->code)->assertSessionHas('status', 'Đơn hàng của bạn đã được huỷ.');

        $order = $this->order->fresh();
        expect($order)->status->toBe(OrderStatus::Cancelled)->cancel_reason->toBe('changed_mind')
            ->and($order->cancelled_at)->not->toBeNull();
        $history = $order->statusHistories()->first();
        expect($history)->from_status->toBe(OrderStatus::Pending)->to_status->toBe(OrderStatus::Cancelled)
            ->changed_by_type->toBe($this->customer->getMorphClass())->changed_by_id->toBe($this->customer->id);

        $this->get('/account/orders/'.$order->code)->assertSee('data-order-cancelled', false)->assertSee('Tôi đổi ý, không muốn mua nữa');
        $this->get('/en/account/orders/'.$order->code)->assertSee('I changed my mind');
    });

    it('puts the units back in stock', function () {
        expect($this->variant->fresh()->stock)->toBe(3);

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'too_slow']);

        expect($this->variant->fresh()->stock)->toBe(5)->and($this->cheapVariant->fresh()->stock)->toBe(50);
    });

    it('stores the customer\'s own words for "other"', function () {
        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'other', 'reason_note' => '  Đặt nhầm màu  ']);

        expect($this->order->fresh()->cancel_reason)->toBe('Đặt nhầm màu');
        $this->get('/account/orders/'.$this->order->code)->assertSee('Đặt nhầm màu');
    });

    it('validates the reason', function (array $input, string $field) {
        $this->from('/account/orders/'.$this->order->code)
            ->post("/account/orders/{$this->order->code}/cancel", $input)->assertSessionHasErrors($field);

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending)->and($this->variant->fresh()->stock)->toBe(3);
    })->with([
        'missing' => [[], 'reason'],
        'unknown' => [['reason' => 'bored'], 'reason'],
        'other without words' => [['reason' => 'other'], 'reason_note'],
        'too long' => [['reason' => 'other', 'reason_note' => str_repeat('a', 256)], 'reason_note'],
    ]);

    it('refuses an order that is no longer pending and changes nothing', function (OrderStatus $status) {
        $this->order->forceFill(['status' => $status])->save();

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])
            ->assertRedirect('/account/orders/'.$this->order->code)->assertSessionHas('error');

        expect($this->order->fresh()->status)->toBe($status)
            ->and($this->order->statusHistories()->count())->toBe(1)
            ->and($this->variant->fresh()->stock)->toBe(3);
    })->with([OrderStatus::Confirmed, OrderStatus::Shipping, OrderStatus::Completed, OrderStatus::Cancelled]);

    it('does not put units back twice', function () {
        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind']);
        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])->assertSessionHas('error');

        expect($this->variant->fresh()->stock)->toBe(5);
    });

    it('answers 404 for another customer\'s order', function () {
        $this->actingAs(User::factory()->create())
            ->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])->assertNotFound();

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    });

    it('sends guests to the login page', function () {
        auth('web')->logout();

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])->assertRedirect('/login');
        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    });

    it('still cancels when a variant was deleted from the catalog', function () {
        $this->cheapVariant->delete();

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'changed_mind'])->assertSessionHasNoErrors();

        expect($this->order->fresh()->status)->toBe(OrderStatus::Cancelled)->and($this->variant->fresh()->stock)->toBe(5);
    });
});

describe('cancelling serial-tracked units', function () {
    it('returns the reserved serials to stock and recounts the variant', function () {
        $this->product->update(['track_serial' => true]);
        ProductSerial::factory()->for($this->variant, 'variant')->count(3)->create();
        $this->variant->update(['stock' => 3]);
        $order = placeOrder($this->customer, [[$this->variant, 2]]);
        expect($this->variant->fresh()->stock)->toBe(1);

        $this->actingAs($this->customer)->post("/account/orders/{$order->code}/cancel", ['reason' => 'changed_mind']);

        expect(ProductSerial::query()->where('status', SerialStatus::InStock)->count())->toBe(3)
            ->and(ProductSerial::query()->whereNotNull('order_item_id')->count())->toBe(0)
            ->and($this->variant->fresh()->stock)->toBe(3);
    });
});

describe('order service cancel', function () {
    it('lets staff cancel a confirmed order and logs the admin', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);
        $order->forceFill(['status' => OrderStatus::Confirmed])->save();
        $admin = Admin::factory()->create();

        app(OrderService::class)->cancel($order, $admin, 'Out of stock at the supplier');

        expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
            ->and($order->statusHistories()->first()->changed_by_type)->toBe($admin->getMorphClass())
            ->and($this->variant->fresh()->stock)->toBe(5);
    });

    it('refuses a customer cancel of a confirmed order', function () {
        $order = placeOrder($this->customer, [[$this->variant, 1]]);
        $order->forceFill(['status' => OrderStatus::Confirmed])->save();

        expect(fn () => app(OrderService::class)->cancel($order, $this->customer, 'changed_mind', byCustomer: true))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('buying again', function () {
    beforeEach(function () {
        $this->order = placeOrder($this->customer, [[$this->variant, 2], [$this->cheapVariant, 1]]);
        $this->actingAs($this->customer);
    });

    it('puts every product back in the cart', function () {
        $this->post("/account/orders/{$this->order->code}/reorder")
            ->assertRedirect('/cart')->assertSessionHas('cart_message', ['level' => 'success', 'text' => 'Đã thêm 2 sản phẩm vào giỏ hàng.']);

        expect(customerCart($this->customer))->toEqual([$this->variant->id => 2, $this->cheapVariant->id => 1]);
    });

    it('adds to what is already in the cart, capped by stock', function () {
        app(CartService::class)->add($this->cheapVariant, 2);
        $this->variant->update(['stock' => 1]);

        $this->post("/account/orders/{$this->order->code}/reorder")->assertSessionHas('cart_message.level', 'success');

        expect(customerCart($this->customer))->toEqual([$this->cheapVariant->id => 3, $this->variant->id => 1]);
    });

    it('skips products that can no longer be bought', function (string $how) {
        match ($how) {
            'hidden' => $this->product->update(['status' => ProductStatus::Inactive]),
            'deleted variant' => $this->variant->delete(),
            'sold out' => $this->variant->update(['stock' => 0]),
            'inactive variant' => $this->variant->update(['is_active' => false]),
        };

        $this->post("/account/orders/{$this->order->code}/reorder")->assertRedirect('/cart')
            ->assertSessionHas('cart_message', ['level' => 'warning', 'text' => 'Đã thêm 1 sản phẩm vào giỏ hàng. 1 sản phẩm không còn bán.']);

        expect(customerCart($this->customer))->toEqual([$this->cheapVariant->id => 1]);
    })->with(['hidden', 'deleted variant', 'sold out', 'inactive variant']);

    it('says so when nothing can be bought', function () {
        $this->variant->update(['stock' => 0]);
        $this->cheapVariant->update(['is_active' => false]);

        $this->post("/account/orders/{$this->order->code}/reorder")
            ->assertSessionHas('cart_message', ['level' => 'error', 'text' => 'Hiện không mua được sản phẩm nào trong đơn này.']);
    });

    it('answers in English under /en', function () {
        $this->post("/en/account/orders/{$this->order->code}/reorder")->assertRedirect('/en/cart')
            ->assertSessionHas('cart_message.text', 'Added 2 products to your cart.');
    });

    it('answers 404 for another customer\'s order', function () {
        $this->actingAs(User::factory()->create())->post("/account/orders/{$this->order->code}/reorder")->assertNotFound();
    });
});

describe('cancellation email and reasons', function () {
    beforeEach(function () {
        Mail::fake();
        $this->order = placeOrder($this->customer, [[$this->variant, 1]]);
        $this->actingAs($this->customer);
    });

    it('emails the customer that the order was cancelled, in the order\'s language', function () {
        $this->order->update(['locale' => 'en']);

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'too_slow']);

        Mail::assertQueued(OrderStatusChanged::class, fn (OrderStatusChanged $mail) => $mail->hasTo($this->customer->email)
            && $mail->locale === 'en' && $mail->order->is($this->order));
        $mail = (new OrderStatusChanged($this->order->fresh()))->locale('en');
        $mail->assertHasSubject("Order {$this->order->code} has been cancelled");
        $mail->assertSeeInHtml('Delivery takes too long');
    });

    it('sends nothing when the order can no longer be cancelled', function () {
        $this->order->update(['status' => OrderStatus::Confirmed]);

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => 'too_slow'])->assertSessionHas('error');

        Mail::assertNothingQueued();
    });

    it('does not offer or accept the reasons staff use', function (string $reason) {
        $this->get('/account/orders/'.$this->order->code)->assertDontSee('value="'.$reason.'"', false);

        $this->post("/account/orders/{$this->order->code}/cancel", ['reason' => $reason])->assertSessionHasErrors('reason');

        expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
    })->with(['customer_request', 'unreachable', 'out_of_stock', 'delivery_failed']);
});
