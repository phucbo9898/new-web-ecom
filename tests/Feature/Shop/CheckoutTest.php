<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\SerialStatus;
use App\Http\Controllers\Shop\CheckoutController;
use App\Mail\OrderPlaced;
use App\Models\Address;
use App\Models\Attribute;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\AddressService;
use App\Support\OrderLinks;
use Database\Seeders\SettingSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->seed(SettingSeeder::class); // shipping 30.000 ₫, free from 5.000.000 ₫
    Mail::fake();

    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->product = shopProduct([
        'name' => ['vi' => 'Điện thoại X', 'en' => 'Phone X'], 'slug' => ['vi' => 'dien-thoai-x', 'en' => 'phone-x'],
        'category_id' => $this->phones->id, 'warranty_months' => 18,
    ], price: 2_000_000, stock: 5);
    $this->variant = $this->product->variants()->first();
    $color = Attribute::factory()->create(['name' => ['vi' => 'Màu sắc', 'en' => 'Color']]);
    $this->variant->options()->attach($color->values()->create(['value' => ['vi' => 'Đen', 'en' => 'Black']])->id);

    $this->cheap = shopProduct(['name' => 'Ốp lưng', 'category_id' => Category::factory()->create()->id], price: 150_000, stock: 50);
    $this->cheapVariant = $this->cheap->variants()->first();

    $this->customer = User::factory()->create(['name' => 'Nguyễn Văn A', 'email' => 'a@example.com', 'phone' => '0901234567']);
});

/** Fill the current shopper's cart (guest or the logged-in customer) through the real endpoint. */
function fillCart(object $test, array $lines): void
{
    foreach ($lines as [$variant, $qty]) {
        $test->postJson('/cart/items', ['variant_id' => $variant->id, 'quantity' => $qty])->assertOk();
    }
}

function shippingInput(array $overrides = []): array
{
    return [
        'recipient_name' => 'Trần Thị B',
        'phone' => '+84 912 345 678',
        'province' => 'TP. Hồ Chí Minh',
        'ward' => 'Phường Sài Gòn',
        'address_line' => '12 Lê Lợi',
        ...$overrides,
    ];
}

/** Guest checkout input; an override set to null leaves the field out (an unticked checkbox). */
function guestInput(array $overrides = []): array
{
    $input = [...shippingInput(), 'email' => 'Guest@Example.com', 'create_account' => '1', 'payment_method' => 'cod', ...$overrides];

    return array_filter($input, fn ($value) => $value !== null);
}

describe('checkout page', function () {
    it('shows the cart lines, totals and an email field to a guest', function () {
        fillCart($this, [[$this->variant, 2]]);

        $this->get('/checkout')->assertOk()
            ->assertSee('Thanh toán')->assertSee('Điện thoại X')->assertSee('Đen')
            ->assertSee('4.000.000 ₫')->assertSee('30.000 ₫')->assertSee('4.030.000 ₫')
            ->assertSee('name="email"', false)->assertSee('data-create-account', false)
            ->assertSee('name="expected_total" value="4030000"', false);
    });

    it('ticks "create an account" by default for a guest', function () {
        fillCart($this, [[$this->variant, 1]]);

        $this->get('/checkout')->assertSee('name="create_account" value="1" checked', false);
    });

    it('is shown in English under /en', function () {
        fillCart($this, [[$this->variant, 1]]);

        $this->get('/en/checkout')->assertOk()->assertSee('Checkout')->assertSee('Phone X')->assertSee('Place order')
            ->assertSee('action="'.url('/en/checkout').'"', false);
    });

    it('lists the customer\'s saved addresses with the default one selected', function () {
        $other = Address::factory()->for($this->customer)->create(['recipient_name' => 'Người khác']);
        $default = app(AddressService::class)->create($this->customer, collect(Address::factory()->raw(['recipient_name' => 'Mặc định']))->except('user_id')->all() + ['is_default' => true]);
        $this->actingAs($this->customer);
        fillCart($this, [[$this->variant, 1]]);

        $response = $this->get('/checkout')->assertOk()
            ->assertSee('data-saved-address="'.$default->id.'"', false)->assertSee('data-saved-address="'.$other->id.'"', false)
            ->assertDontSee('name="email"', false)->assertSee('a@example.com');
        expect($response->viewData('addresses')->first()->id)->toBe($default->id);
    });

    it('prefills the new address with the customer\'s name and phone when they have none saved', function () {
        $this->actingAs($this->customer);
        fillCart($this, [[$this->variant, 1]]);

        $this->get('/checkout')->assertOk()->assertSee('value="Nguyễn Văn A"', false)->assertSee('value="0901234567"', false)
            ->assertSee('data-save-address', false);
    });

    it('sends an empty cart back to the cart page', function () {
        $this->get('/checkout')->assertRedirect('/cart')->assertSessionHas('cart_message.text', 'Giỏ hàng của bạn đang trống.');
    });

    it('sends a cart with an issue back to the cart page', function () {
        fillCart($this, [[$this->variant, 3]]);
        $this->variant->update(['stock' => 1]);

        $this->get('/checkout')->assertRedirect('/cart')->assertSessionHas('cart_message.level', 'warning');
    });

    it('links the cart page to checkout', function () {
        fillCart($this, [[$this->variant, 1]]);

        $this->get('/cart')->assertSee('href="'.url('/checkout').'" data-checkout', false);
        $this->get('/en/cart')->assertSee('href="'.url('/en/checkout').'" data-checkout', false);
    });

    it('brings a guest back to checkout after logging in from it', function () {
        fillCart($this, [[$this->variant, 1]]);
        $this->get('/checkout');

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'password'])->assertRedirect('/checkout');
        $this->get('/checkout')->assertOk()->assertSee('Điện thoại X');
    });
});

describe('customer places a COD order', function () {
    beforeEach(function () {
        $this->address = app(AddressService::class)->create($this->customer, [
            'recipient_name' => 'Nguyễn Văn A', 'phone' => '0901234567', 'province' => 'TP. Hà Nội',
            'ward' => 'Phường Hoàn Kiếm', 'address_line' => '1 Tràng Tiền',
        ]);
        $this->actingAs($this->customer);
        fillCart($this, [[$this->variant, 2], [$this->cheapVariant, 1]]);
    });

    it('creates the order with a snapshot of the items and the saved address', function () {
        $response = $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod', 'note' => 'Gọi trước khi giao', 'expected_total' => 4_180_000]);

        $order = Order::query()->sole();
        $response->assertRedirect(OrderLinks::order($order));
        expect($order)
            ->user_id->toBe($this->customer->id)
            ->status->toBe(OrderStatus::Pending)
            ->payment_method->toBe(PaymentMethod::Cod)
            ->payment_status->toBe(PaymentStatus::Unpaid)
            ->subtotal->toBe(4_150_000)->shipping_fee->toBe(30_000)->total->toBe(4_180_000)
            ->customer_email->toBe('a@example.com')
            ->shipping_name->toBe('Nguyễn Văn A')->shipping_phone->toBe('0901234567')
            ->shipping_province->toBe('TP. Hà Nội')->shipping_ward->toBe('Phường Hoàn Kiếm')
            ->shipping_address_line->toBe('1 Tràng Tiền')->shipping_district->toBeNull()
            ->note->toBe('Gọi trước khi giao')->locale->toBe('vi')
            ->code->toMatch('/^TS\d{6}[2-9A-HJ-NP-Z]{6}$/');

        $item = $order->items()->where('product_variant_id', $this->variant->id)->sole();
        expect($item)->product_name->toBe('Điện thoại X')->variant_name->toBe('Đen')->sku->toBe($this->variant->sku)
            ->unit_price->toBe(2_000_000)->quantity->toBe(2)->line_total->toBe(4_000_000)->warranty_months->toBe(18);
    });

    it('takes the units out of stock and empties the cart', function () {
        $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod']);

        expect($this->variant->fresh()->stock)->toBe(3)
            ->and($this->cheapVariant->fresh()->stock)->toBe(49)
            ->and(Cart::query()->sole()->items()->count())->toBe(0);
        $this->get('/cart')->assertSee('data-cart-empty', false);
    });

    it('logs the first status in the history, placed by the customer', function () {
        $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod']);

        $history = Order::query()->sole()->statusHistories()->sole();
        expect($history)->from_status->toBeNull()->to_status->toBe(OrderStatus::Pending)
            ->changed_by_type->toBe($this->customer->getMorphClass())->changed_by_id->toBe($this->customer->id);
    });

    it('queues the confirmation email to the customer in the order language', function () {
        $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod']);

        $order = Order::query()->sole();
        Mail::assertQueued(OrderPlaced::class, fn (OrderPlaced $mail) => $mail->hasTo('a@example.com')
            && $mail->locale === 'vi' && $mail->order->is($order) && $mail->newAccount === null);
    });

    it('records the English locale for an order placed under /en', function () {
        $this->post('/en/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod'])
            ->assertRedirect(OrderLinks::order(Order::query()->sole(), 'en'));

        expect(Order::query()->sole()->locale)->toBe('en');
        Mail::assertQueued(OrderPlaced::class, fn (OrderPlaced $mail) => $mail->locale === 'en');
    });

    it('ships to a new address and saves it to the address book when asked', function () {
        $this->post('/checkout', [...shippingInput(), 'save_address' => '1', 'payment_method' => 'cod'])->assertSessionHasNoErrors();

        expect(Order::query()->sole())->shipping_name->toBe('Trần Thị B')->shipping_phone->toBe('0912345678')
            ->and($this->customer->addresses()->count())->toBe(2)
            ->and($this->customer->addresses()->where('recipient_name', 'Trần Thị B')->sole()->is_default)->toBeFalse();
    });

    it('ships to a new address without saving it when unticked', function () {
        $this->post('/checkout', [...shippingInput(), 'payment_method' => 'cod'])->assertSessionHasNoErrors();

        expect(Order::query()->sole()->shipping_name)->toBe('Trần Thị B')->and($this->customer->addresses()->count())->toBe(1);
    });

    it('does not save the new address when the address book is full', function () {
        Address::factory()->for($this->customer)->count(AddressService::MAX_PER_USER - 1)->create();

        $this->post('/checkout', [...shippingInput(), 'save_address' => '1', 'payment_method' => 'cod'])->assertSessionHasNoErrors();

        expect(Order::query()->count())->toBe(1)->and($this->customer->addresses()->count())->toBe(AddressService::MAX_PER_USER);
    });

    it('refuses another customer\'s address', function () {
        $foreign = Address::factory()->create();

        $this->post('/checkout', ['address_id' => $foreign->id, 'payment_method' => 'cod'])->assertSessionHasErrors('address_id');
        expect(Order::query()->count())->toBe(0);
    });

    it('charges the flat shipping fee under the free shipping threshold', function () {
        $this->delete('/cart');
        fillCart($this, [[$this->cheapVariant, 2]]);

        $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod']);

        expect(Order::query()->sole())->subtotal->toBe(300_000)->shipping_fee->toBe(30_000)->total->toBe(330_000);
    });

    it('lets an unverified customer check out', function () {
        $this->customer->forceFill(['email_verified_at' => null])->save();

        $this->post('/checkout', ['address_id' => $this->address->id, 'payment_method' => 'cod'])->assertSessionHasNoErrors();
        expect(Order::query()->count())->toBe(1);
    });
});

describe('validation', function () {
    beforeEach(function () {
        fillCart($this, [[$this->variant, 1]]);
    });

    it('requires the shipping fields, email and payment method', function () {
        $this->post('/checkout', [])
            ->assertSessionHasErrors(['email', 'recipient_name', 'phone', 'province', 'ward', 'address_line', 'payment_method']);
        expect(Order::query()->count())->toBe(0);
    });

    it('rejects bad values', function (array $input, string $field) {
        $this->post('/checkout', guestInput($input))->assertSessionHasErrors($field);
        expect(Order::query()->count())->toBe(0);
    })->with([
        'invalid email' => [['email' => 'not-an-email'], 'email'],
        'invalid phone' => [['phone' => '12345'], 'phone'],
        'unknown province' => [['province' => 'Quận 1'], 'province'],
        'too long note' => [['note' => str_repeat('a', 501)], 'note'],
        'online payment not offered yet' => [['payment_method' => 'vnpay'], 'payment_method'],
        'unknown payment method' => [['payment_method' => 'bitcoin'], 'payment_method'],
    ]);

    it('shows the validation messages in Vietnamese and English', function () {
        $this->from('/checkout')->post('/checkout', guestInput(['phone' => '123']))->assertSessionHasErrors(['phone' => 'Vui lòng nhập số điện thoại Việt Nam hợp lệ.']);
        $this->from('/en/checkout')->post('/en/checkout', guestInput(['phone' => '123']))->assertSessionHasErrors(['phone' => 'Please enter a valid Vietnamese phone number.']);
    });

    it('sends the shopper back to review when the total changed since the page was shown', function () {
        $this->variant->update(['price' => 2_500_000]);

        $this->post('/checkout', guestInput(['expected_total' => 2_030_000]))
            ->assertRedirect('/checkout')->assertSessionHas('error', 'Giá sản phẩm trong giỏ đã thay đổi. Vui lòng xem lại tổng tiền và đặt hàng lại.');

        expect(Order::query()->count())->toBe(0)->and(User::query()->where('email', 'guest@example.com')->exists())->toBeFalse()
            ->and($this->variant->fresh()->stock)->toBe(5);
    });

    it('places the order when the shown total still matches', function () {
        $this->post('/checkout', guestInput(['expected_total' => 2_030_000]))->assertSessionHasNoErrors();

        expect(Order::query()->sole()->total)->toBe(2_030_000);
    });
});

describe('stock and availability at the moment of ordering', function () {
    it('refuses the order and keeps the cart when a product sold out meanwhile', function (string $how) {
        fillCart($this, [[$this->variant, 2], [$this->cheapVariant, 1]]);
        match ($how) {
            'sold out' => $this->variant->update(['stock' => 0]),
            'not enough stock' => $this->variant->update(['stock' => 1]),
            'inactive variant' => $this->variant->update(['is_active' => false]),
            'hidden product' => $this->product->update(['status' => ProductStatus::Inactive]),
            'deleted product' => $this->product->delete(),
            'inactive category' => $this->phones->update(['is_active' => false]),
        };

        $this->post('/checkout', guestInput())->assertRedirect('/cart')->assertSessionHas('cart_message.level', 'warning');

        expect(Order::query()->count())->toBe(0)
            ->and($this->cheapVariant->fresh()->stock)->toBe(50)
            ->and(Cart::query()->sole()->items()->count())->toBe(2)
            ->and(User::query()->where('email', 'guest@example.com')->exists())->toBeFalse();
        Mail::assertNothingQueued();
    })->with(['sold out', 'not enough stock', 'inactive variant', 'hidden product', 'deleted product', 'inactive category']);

    it('sends an empty cart back to the cart page on submit', function () {
        $this->post('/checkout', guestInput())->assertRedirect('/cart');
        expect(Order::query()->count())->toBe(0);
    });

    it('sells the last units in stock', function () {
        fillCart($this, [[$this->variant, 5]]);

        $this->post('/checkout', guestInput())->assertSessionHasNoErrors();

        expect($this->variant->fresh()->stock)->toBe(0);
    });
});

describe('serial-tracked products', function () {
    beforeEach(function () {
        $this->product->update(['track_serial' => true]);
        $this->serials = ProductSerial::factory()->for($this->variant, 'variant')->count(3)->create();
        $this->variant->update(['stock' => 3]);
    });

    it('reserves serials for the order item and recounts stock from in-stock serials', function () {
        fillCart($this, [[$this->variant, 2]]);

        $this->post('/checkout', guestInput())->assertSessionHasNoErrors();

        $item = Order::query()->sole()->items()->sole();
        $reserved = ProductSerial::query()->where('status', SerialStatus::Reserved)->get();
        expect($reserved)->toHaveCount(2)
            ->and($reserved->pluck('order_item_id')->unique()->all())->toBe([$item->id])
            ->and($reserved->pluck('sold_at')->filter())->toBeEmpty()
            ->and(ProductSerial::query()->where('status', SerialStatus::InStock)->count())->toBe(1)
            ->and($this->variant->fresh()->stock)->toBe(1);
    });

    it('refuses the order when fewer serials are in stock than the stock says', function () {
        fillCart($this, [[$this->variant, 3]]);
        $this->serials->first()->update(['status' => SerialStatus::Defective]);

        $this->post('/checkout', guestInput())->assertRedirect('/cart');

        expect(Order::query()->count())->toBe(0)
            ->and(ProductSerial::query()->where('status', SerialStatus::Reserved)->count())->toBe(0)
            ->and($this->variant->fresh()->stock)->toBe(3);
    });
});

describe('guest checkout', function () {
    beforeEach(function () {
        fillCart($this, [[$this->variant, 1]]);
    });

    it('creates an account without a password, unverified, and does not log the guest in', function () {
        $this->post('/checkout', guestInput())->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'guest@example.com')->sole();
        expect($user)->password->toBeNull()->email_verified_at->toBeNull()
            ->name->toBe('Trần Thị B')->phone->toBe('0912345678')->locale->toBe('vi')
            ->and(Order::query()->sole()->user_id)->toBe($user->id)
            ->and(Order::query()->sole()->customer_email)->toBe('guest@example.com');
        $this->assertGuest('web');
    });

    it('makes the checkout address the new account\'s default address', function () {
        $this->post('/checkout', guestInput());

        $address = User::query()->where('email', 'guest@example.com')->sole()->addresses()->sole();
        expect($address)->is_default->toBeTrue()->recipient_name->toBe('Trần Thị B')->address_line->toBe('12 Lê Lợi');
    });

    it('creates the account in English for an order placed under /en', function () {
        $this->post('/en/checkout', guestInput());

        expect(User::query()->where('email', 'guest@example.com')->sole()->locale)->toBe('en');
    });

    it('creates no account when the guest unticks the box', function () {
        $this->post('/checkout', guestInput(['create_account' => null]))->assertSessionHasNoErrors();

        expect(User::query()->where('email', 'guest@example.com')->exists())->toBeFalse()
            ->and(Order::query()->sole()->user_id)->toBeNull();
        Mail::assertQueued(OrderPlaced::class, fn (OrderPlaced $mail) => $mail->hasTo('guest@example.com') && $mail->newAccount === null);
    });

    it('queues the confirmation email with the new account', function () {
        $this->post('/checkout', guestInput());

        $user = User::query()->where('email', 'guest@example.com')->sole();
        Mail::assertQueued(OrderPlaced::class, fn (OrderPlaced $mail) => $mail->hasTo('guest@example.com') && $mail->newAccount?->is($user));
    });

    it('logs the first status with nobody as the author when no account is created', function () {
        $this->post('/checkout', guestInput(['create_account' => null]));

        expect(Order::query()->sole()->statusHistories()->sole())->changed_by_type->toBeNull()->changed_by_id->toBeNull();
    });

    it('refuses an email that already has an account and keeps the cart', function (string $email) {
        $this->from('/checkout')->post('/checkout', guestInput(['email' => $email]))
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['email' => 'Email này đã có tài khoản. Vui lòng đăng nhập để đặt hàng (giỏ hàng vẫn được giữ), hoặc đặt lại mật khẩu nếu bạn chưa đặt.']);

        expect(Order::query()->count())->toBe(0)->and(Cart::query()->sole()->items()->count())->toBe(1);
        $this->assertGuest('web');
    })->with(['a@example.com', 'A@Example.COM ']);

    it('limits the number of guest orders per IP per hour', function () {
        foreach (range(1, CheckoutController::MAX_GUEST_ORDERS_PER_HOUR) as $i) {
            fillCart($this, [[$this->cheapVariant, 1]]);
            $this->post('/checkout', guestInput(['email' => "g{$i}@example.com", 'create_account' => null]))->assertSessionHasNoErrors();
        }
        fillCart($this, [[$this->cheapVariant, 1]]);

        $this->from('/checkout')->post('/checkout', guestInput(['email' => 'late@example.com']))
            ->assertRedirect('/checkout')->assertSessionHas('error');
        expect(Order::query()->count())->toBe(CheckoutController::MAX_GUEST_ORDERS_PER_HOUR);
    });

    it('does not apply the guest limit to logged-in customers', function () {
        RateLimiter::increment('guest-orders:127.0.0.1', amount: 100);
        $this->actingAs($this->customer);
        fillCart($this, [[$this->cheapVariant, 1]]);

        $this->post('/checkout', [...shippingInput(), 'payment_method' => 'cod'])->assertSessionHasNoErrors();
        expect(Order::query()->count())->toBe(1);
    });
});

describe('thank-you page', function () {
    beforeEach(function () {
        fillCart($this, [[$this->variant, 1]]);
        $this->post('/checkout', guestInput(['note' => 'Giao giờ hành chính']));
        $this->order = Order::query()->sole();
    });

    it('opens from the signed link with the order details', function () {
        $this->get(OrderLinks::order($this->order))->assertOk()
            ->assertSee($this->order->code)->assertSee('Cảm ơn bạn đã đặt hàng!')
            ->assertSee('Điện thoại X')->assertSee('2.030.000 ₫')->assertSee('12 Lê Lợi, Phường Sài Gòn, TP. Hồ Chí Minh')
            ->assertSee('Giao giờ hành chính')->assertSee('Thanh toán khi nhận hàng')
            ->assertSee('data-set-password-hint', false);
    });

    it('opens in English from the English signed link, with language links that keep a signature', function () {
        $response = $this->get(OrderLinks::order($this->order, 'en'))->assertOk()->assertSee('Thank you for your order!')->assertSee('Cash on delivery');

        $this->get($response->viewData('alternateUrls')['vi'])->assertOk()->assertSee('Cảm ơn bạn đã đặt hàng!');
    });

    it('refuses a link without a valid signature', function () {
        $this->get('/checkout/complete/'.$this->order->code)->assertForbidden();
        $this->get(OrderLinks::order($this->order).'x')->assertForbidden();

        $other = tap($this->order->replicate()->fill(['code' => 'TS261214ZZZZZZ']))->save();
        $tampered = str_replace($this->order->code, $other->code, OrderLinks::order($this->order));
        $this->get($tampered)->assertForbidden();
    });

    it('opens for the customer who owns the order without a signature', function () {
        $user = User::query()->where('email', 'guest@example.com')->sole();

        $this->actingAs($user)->get('/checkout/complete/'.$this->order->code)->assertOk()->assertDontSee('data-set-password-hint', false);
    });

    it('refuses another customer without a signature', function () {
        $this->actingAs($this->customer)->get('/checkout/complete/'.$this->order->code)->assertForbidden();
    });

    it('answers 404 for an unknown order code', function () {
        $this->get('/checkout/complete/TS000000AAAAAA')->assertNotFound();
    });
});

describe('confirmation email', function () {
    it('renders the order and the set-password link for a new account', function () {
        fillCart($this, [[$this->variant, 1]]);
        $this->post('/checkout', guestInput());
        $order = Order::query()->sole();
        $user = User::query()->where('email', 'guest@example.com')->sole();

        $html = (new OrderPlaced($order, $user))->locale('vi')->render();

        expect($html)->toContain($order->code)->toContain('Điện thoại X')->toContain('2.030.000 ₫')
            ->toContain('Đặt mật khẩu')->toContain('/account/set-password/'.$user->id)
            ->toContain(e(OrderLinks::order($order, 'vi')));
    });

    it('renders in English with English links', function () {
        fillCart($this, [[$this->variant, 1]]);
        $this->post('/en/checkout', guestInput());
        $order = Order::query()->sole();
        $user = User::query()->where('email', 'guest@example.com')->sole();

        $html = (new OrderPlaced($order, $user))->locale('en')->render();

        expect($html)->toContain('Thank you for your order!')->toContain('Phone X')->toContain('Set your password')
            ->toContain('/en/account/set-password/'.$user->id)->toContain('/en/checkout/complete/'.$order->code);
    });

    it('has no set-password link once the password is set or for a customer', function () {
        $this->actingAs($this->customer);
        fillCart($this, [[$this->variant, 1]]);
        $this->post('/checkout', [...shippingInput(), 'payment_method' => 'cod']);
        Auth::guard('web')->logout();
        $order = Order::query()->sole();

        expect((new OrderPlaced($order))->render())->not->toContain('set-password')
            ->and((new OrderPlaced($order, $this->customer))->render())->not->toContain('set-password');
    });

    it('is queued after the transaction commits', function () {
        expect((new OrderPlaced(new Order))->afterCommit)->toBeTrue();
    });
});
