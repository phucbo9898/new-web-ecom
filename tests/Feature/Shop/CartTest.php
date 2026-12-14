<?php

use App\Enums\ProductStatus;
use App\Models\Admin;
use App\Models\Attribute;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use Database\Seeders\SettingSeeder;

beforeEach(function () {
    $this->seed(SettingSeeder::class); // shipping 30.000 ₫, free from 5.000.000 ₫

    $this->phones = Category::factory()->create(['name' => ['vi' => 'Điện thoại', 'en' => 'Phones'], 'slug' => ['vi' => 'dien-thoai', 'en' => 'phones']]);
    $this->product = shopProduct([
        'name' => ['vi' => 'Điện thoại X', 'en' => 'Phone X'], 'slug' => ['vi' => 'dien-thoai-x', 'en' => 'phone-x'],
        'category_id' => $this->phones->id,
    ], price: 2_000_000, stock: 5);
    $this->variant = $this->product->variants()->first();

    $color = Attribute::factory()->create(['name' => ['vi' => 'Màu sắc', 'en' => 'Color']]);
    $this->variant->options()->attach($color->values()->create(['value' => ['vi' => 'Đen', 'en' => 'Black']])->id);

    $accessories = Category::factory()->create();
    $this->cheap = shopProduct(['name' => 'Ốp lưng', 'category_id' => $accessories->id], price: 150_000, stock: 50);
    $this->cheapVariant = $this->cheap->variants()->first();
});

function addToCart(object $test, ProductVariant $variant, int $quantity = 1)
{
    return $test->postJson('/cart/items', ['variant_id' => $variant->id, 'quantity' => $quantity]);
}

/** variant id => quantity of the only cart in the database (or of the given cart). */
function cartQuantities(?Cart $cart = null): array
{
    $cart ??= Cart::query()->sole();

    return $cart->items()->pluck('quantity', 'product_variant_id')->all();
}

/** Make $test->product (or its variant) unsellable in the given way. */
function breakCartProduct(object $test, string $how): void
{
    match ($how) {
        'draft product' => $test->product->update(['status' => ProductStatus::Draft]),
        'inactive product' => $test->product->update(['status' => ProductStatus::Inactive]),
        'deleted product' => $test->product->delete(),
        'inactive category' => $test->phones->update(['is_active' => false]),
        'inactive parent category' => $test->phones->update(['parent_id' => Category::factory()->create(['is_active' => false])->id]),
        'inactive variant' => $test->variant->update(['is_active' => false]),
        'sold out' => $test->variant->update(['stock' => 0]),
        'not enough stock' => $test->variant->update(['stock' => 2]),
    };
}

describe('adding', function () {
    it('lets a guest add a variant to a cart kept in the session', function () {
        addToCart($this, $this->variant, 2)
            ->assertOk()
            ->assertJson(['ok' => true, 'result' => 'added', 'level' => 'success', 'count' => 2, 'quantity' => 2, 'message' => 'Đã thêm vào giỏ hàng.']);

        $cart = Cart::query()->sole();
        expect($cart->user_id)->toBeNull()
            ->and(session('cart_id'))->toBe($cart->id)
            ->and(cartQuantities())->toBe([$this->variant->id => 2]);
    });

    it('adds up the quantity when the same variant is added again', function () {
        addToCart($this, $this->variant);
        addToCart($this, $this->variant, 2)->assertJson(['count' => 3, 'quantity' => 3]);
        addToCart($this, $this->cheapVariant)->assertJson(['count' => 4]);

        expect(cartQuantities())->toBe([$this->variant->id => 3, $this->cheapVariant->id => 1]);
    });

    it('keeps a customer cart on the account', function () {
        $user = User::factory()->create();

        $this->actingAs($user);
        addToCart($this, $this->variant)->assertOk();

        expect(Cart::query()->sole()->user_id)->toBe($user->id)
            ->and(session('cart_id'))->toBeNull();
    });

    it('defaults the quantity to one', function () {
        $this->postJson('/cart/items', ['variant_id' => $this->variant->id])->assertJson(['quantity' => 1]);
    });

    it('redirects a plain form back with a flash message', function () {
        $this->from('/product/dien-thoai-x')
            ->post('/cart/items', ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertRedirect('/product/dien-thoai-x')
            ->assertSessionHas('cart_message', ['level' => 'success', 'text' => 'Đã thêm vào giỏ hàng.']);
    });

    it('goes to the cart after "buy now"', function () {
        $this->from('/product/dien-thoai-x')
            ->post('/cart/items', ['variant_id' => $this->variant->id, 'buy_now' => 1])
            ->assertRedirect('/cart');

        $this->from('/en/product/phone-x')
            ->post('/en/cart/items', ['variant_id' => $this->cheapVariant->id, 'buy_now' => 1])
            ->assertRedirect('/en/cart');
    });

    it('stays on the product page when "buy now" fails', function () {
        $this->variant->update(['stock' => 0]);

        $this->from('/product/dien-thoai-x')
            ->post('/cart/items', ['variant_id' => $this->variant->id, 'buy_now' => 1])
            ->assertRedirect('/product/dien-thoai-x')
            ->assertSessionHas('cart_message.level', 'error');
    });

    it('answers in English on /en', function () {
        $this->postJson('/en/cart/items', ['variant_id' => $this->variant->id])->assertJson(['message' => 'Added to your cart.']);
    });
});

describe('validation', function () {
    it('rejects bad input', function (array $data, string $field) {
        $this->postJson('/cart/items', $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        expect(CartItem::count())->toBe(0);
    })->with([
        'no variant' => [[], 'variant_id'],
        'variant not a number' => [['variant_id' => 'abc'], 'variant_id'],
        'unknown variant' => [['variant_id' => 999_999], 'variant_id'],
        'quantity zero' => [fn () => ['variant_id' => $this->variant->id, 'quantity' => 0], 'quantity'],
        'quantity negative' => [fn () => ['variant_id' => $this->variant->id, 'quantity' => -2], 'quantity'],
        'quantity over the limit' => [fn () => ['variant_id' => $this->variant->id, 'quantity' => CartService::MAX_PER_ITEM + 1], 'quantity'],
        'quantity not a number' => [fn () => ['variant_id' => $this->variant->id, 'quantity' => 'two'], 'quantity'],
    ]);

    it('rejects a bad quantity when updating', function (mixed $quantity) {
        addToCart($this, $this->variant);
        $item = CartItem::query()->sole();

        $this->patchJson("/cart/items/{$item->id}", ['quantity' => $quantity])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        expect($item->fresh()->quantity)->toBe(1);
    })->with([null, -1, 'x', CartService::MAX_PER_ITEM + 1]);
});

describe('what can be added', function () {
    it('refuses an inactive variant', function () {
        $this->variant->update(['is_active' => false]);

        addToCart($this, $this->variant)->assertUnprocessable()
            ->assertJson(['ok' => false, 'result' => 'unavailable', 'level' => 'error', 'message' => 'Sản phẩm này không còn được bán.']);
        expect(CartItem::count())->toBe(0);
    });

    it('refuses a product the shop does not show', function (string $how) {
        breakCartProduct($this, $how);

        addToCart($this, $this->variant)->assertUnprocessable()->assertJson(['result' => 'unavailable']);
        expect(CartItem::count())->toBe(0);
    })->with(['draft product', 'deleted product', 'inactive category', 'inactive parent category']);

    it('refuses an out-of-stock variant', function () {
        $this->variant->update(['stock' => 0]);

        addToCart($this, $this->variant)->assertUnprocessable()
            ->assertJson(['result' => 'out_of_stock', 'message' => 'Sản phẩm này đã hết hàng.']);
        expect(CartItem::count())->toBe(0);
    });

    it('caps the quantity at the stock', function () {
        addToCart($this, $this->variant, 3);
        addToCart($this, $this->variant, 4)
            ->assertOk()
            ->assertJson(['result' => 'limited_by_stock', 'level' => 'warning', 'quantity' => 5, 'count' => 5,
                'message' => 'Chỉ còn 5 sản phẩm nên giỏ hàng của bạn có 5.']);

        expect(cartQuantities())->toBe([$this->variant->id => 5]);
    });

    it('caps the quantity at the per-product limit', function () {
        addToCart($this, $this->cheapVariant, 8);
        addToCart($this, $this->cheapVariant, 5)
            ->assertOk()
            ->assertJson(['result' => 'limited_by_max', 'quantity' => CartService::MAX_PER_ITEM, 'message' => 'Mỗi sản phẩm chỉ mua tối đa 10 chiếc.']);

        expect(cartQuantities())->toBe([$this->cheapVariant->id => CartService::MAX_PER_ITEM]);
    });

    it('accepts exactly the stock', function () {
        addToCart($this, $this->variant, 5)->assertJson(['result' => 'added', 'quantity' => 5]);
    });
});

describe('changing the cart', function () {
    beforeEach(function () {
        addToCart($this, $this->variant, 2);
        $this->item = CartItem::query()->sole();
    });

    it('updates the quantity', function () {
        $this->patch("/cart/items/{$this->item->id}", ['quantity' => 4])
            ->assertRedirect('/cart')
            ->assertSessionHas('cart_message', ['level' => 'success', 'text' => 'Đã cập nhật giỏ hàng.']);

        expect($this->item->fresh()->quantity)->toBe(4);
    });

    it('caps an update at the stock', function () {
        $this->patchJson("/cart/items/{$this->item->id}", ['quantity' => 9])
            ->assertOk()->assertJson(['result' => 'limited_by_stock', 'quantity' => 5]);

        expect($this->item->fresh()->quantity)->toBe(5);
    });

    it('removes the line when the quantity is set to zero', function () {
        $this->patchJson("/cart/items/{$this->item->id}", ['quantity' => 0])
            ->assertOk()->assertJson(['result' => 'removed', 'count' => 0]);

        expect(CartItem::count())->toBe(0);
    });

    it('refuses to raise the quantity of a product that was hidden', function () {
        $this->product->update(['status' => ProductStatus::Inactive]);

        $this->patchJson("/cart/items/{$this->item->id}", ['quantity' => 3])->assertUnprocessable()->assertJson(['result' => 'unavailable']);
        expect($this->item->fresh()->quantity)->toBe(2);
    });

    it('removes a line', function () {
        $this->delete("/cart/items/{$this->item->id}")
            ->assertRedirect('/cart')
            ->assertSessionHas('cart_message.text', 'Đã xoá khỏi giỏ hàng.');

        expect(CartItem::count())->toBe(0);
    });

    it('empties the cart', function () {
        addToCart($this, $this->cheapVariant);

        $this->delete('/cart')->assertRedirect('/cart')->assertSessionHas('cart_message.text', 'Đã xoá hết sản phẩm trong giỏ hàng.');
        expect(CartItem::count())->toBe(0);
    });

    it('does not let a shopper change another cart', function () {
        $other = Cart::query()->create(['user_id' => User::factory()->create()->id]);
        $foreign = $other->items()->create(['product_variant_id' => $this->cheapVariant->id, 'quantity' => 1]);

        $this->patch("/cart/items/{$foreign->id}", ['quantity' => 3])->assertNotFound();
        $this->delete("/cart/items/{$foreign->id}")->assertNotFound();

        expect($foreign->fresh()->quantity)->toBe(1);
    });

    it('answers 404 for a line without a cart', function () {
        $this->flushSession();

        $this->patch("/cart/items/{$this->item->id}", ['quantity' => 3])->assertNotFound();
        $this->delete("/cart/items/{$this->item->id}")->assertNotFound();
    });
});

describe('cart page', function () {
    it('lists the lines with prices, shipping and total', function () {
        addToCart($this, $this->variant, 2);
        addToCart($this, $this->cheapVariant, 1);

        $response = $this->get('/cart')->assertOk()
            ->assertSee('Giỏ hàng')
            ->assertSeeInOrder(['Điện thoại X', 'Đen', '2.000.000 ₫', '4.000.000 ₫', 'Ốp lưng', '150.000 ₫'])
            ->assertSee('href="'.url('/product/dien-thoai-x?variant='.$this->variant->id).'"', false)
            ->assertSee('3 sản phẩm');

        expect($response->viewData('summary'))->toMatchArray([
            'count' => 3, 'subtotal' => 4_150_000, 'shipping_fee' => 30_000, 'total' => 4_180_000, 'has_issues' => false,
        ]);
        $response->assertSee('Mua thêm 850.000 ₫ để được miễn phí vận chuyển.');
    });

    it('ships for free from the threshold', function () {
        addToCart($this, $this->variant, 3); // 6.000.000 ₫

        $response = $this->get('/cart')->assertOk()->assertDontSee('data-free-shipping-hint', false);
        expect($response->viewData('summary'))->toMatchArray(['subtotal' => 6_000_000, 'shipping_fee' => 0, 'total' => 6_000_000]);
        $response->assertSeeInOrder(['Phí vận chuyển', 'Miễn phí']);
    });

    it('shows the English page with English names and slugs', function () {
        addToCart($this, $this->variant);

        $this->get('/en/cart')->assertOk()
            ->assertSee('Shopping cart')
            ->assertSeeInOrder(['Phone X', 'Black'])
            ->assertSee('href="'.url('/en/product/phone-x?variant='.$this->variant->id).'"', false);
    });

    it('shows an empty state', function () {
        $this->get('/cart')->assertOk()->assertSee('Giỏ hàng của bạn đang trống')->assertSee('data-cart-empty', false);
        $this->get('/en/cart')->assertOk()->assertSee('Your cart is empty');
    });

    it('flags lines that can no longer be bought and leaves them out of the totals', function (string $how, string $issue) {
        addToCart($this, $this->variant, 3);
        addToCart($this, $this->cheapVariant, 2);
        breakCartProduct($this, $how);

        $response = $this->get('/cart')->assertOk()
            ->assertSee('data-issue="'.$issue.'"', false)
            ->assertSee('data-cart-has-issues', false);

        expect($response->viewData('summary'))->toMatchArray(['subtotal' => 300_000, 'has_issues' => true, 'count' => 5]);
    })->with([
        ['inactive product', 'unavailable'],
        ['deleted product', 'unavailable'],
        ['inactive category', 'unavailable'],
        ['inactive variant', 'unavailable'],
        ['sold out', 'out_of_stock'],
        ['not enough stock', 'not_enough_stock'],
    ]);

    it('keeps the checkout button off while a line has an issue', function () {
        addToCart($this, $this->variant);
        $this->variant->update(['stock' => 0]);

        $this->get('/cart')->assertSee('Đã hết hàng. Vui lòng xoá khỏi giỏ để tiếp tục.')->assertSee('data-checkout', false);
    });

    it('shows the item count in the header badge', function () {
        $this->get('/')->assertSee('data-cart-count>0<', false);

        addToCart($this, $this->variant, 2);
        addToCart($this, $this->cheapVariant, 3);

        $this->get('/')->assertSee('data-cart-count>5<', false);
    });
});

describe('logging in', function () {
    it('merges the guest cart into the customer cart, capped by stock', function () {
        $user = User::factory()->create();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $cart->items()->create(['product_variant_id' => $this->variant->id, 'quantity' => 3]);

        addToCart($this, $this->variant, 4);
        addToCart($this, $this->cheapVariant, 2);
        $guestCart = Cart::query()->whereNull('user_id')->sole();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        expect(Cart::find($guestCart->id))->toBeNull()
            ->and(Cart::count())->toBe(1)
            ->and(cartQuantities($cart))->toBe([$this->variant->id => 5, $this->cheapVariant->id => 2])
            ->and(session('cart_id'))->toBeNull();

        $this->get('/cart')->assertSee('data-cart-count>7<', false);
    });

    it('gives the guest cart to a customer who had none', function () {
        $user = User::factory()->create();
        addToCart($this, $this->variant, 2);
        $guestCart = Cart::query()->sole();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        expect($guestCart->fresh()->user_id)->toBe($user->id)
            ->and($guestCart->fresh()->session_id)->toBeNull();
    });

    it('keeps the guest cart when a customer registers', function () {
        addToCart($this, $this->variant, 2);

        $this->post('/register', [
            'name' => 'Khách mới', 'email' => 'new@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect();

        expect(Cart::query()->sole()->user_id)->toBe(User::where('email', 'new@example.com')->value('id'))
            ->and(cartQuantities())->toBe([$this->variant->id => 2]);
    });

    it('does not touch the guest cart when staff log in to the admin', function () {
        Admin::factory()->create(['email' => 'staff@example.com']);
        addToCart($this, $this->variant);
        $guestCart = Cart::query()->sole();

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password']);

        expect($guestCart->fresh()->user_id)->toBeNull()
            ->and(session('cart_id'))->toBe($guestCart->id);
    });

    it('keeps the customer cart after logging out and in again', function () {
        $user = User::factory()->create();
        $this->actingAs($user);
        addToCart($this, $this->variant, 2);

        $this->post('/logout');
        $this->get('/cart')->assertSee('data-cart-empty', false);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/cart')->assertSee('Điện thoại X');
        expect(cartQuantities())->toBe([$this->variant->id => 2]);
    });
});

it('prunes guest carts untouched for 30 days but keeps customer carts', function () {
    $old = Cart::query()->create(['session_id' => 'old']);
    $recent = Cart::query()->create(['session_id' => 'recent']);
    $customer = Cart::query()->create(['user_id' => User::factory()->create()->id]);
    Cart::query()->whereKey([$old->id, $customer->id])->update(['updated_at' => now()->subDays(CartService::GUEST_CART_DAYS + 1)]);
    Cart::query()->whereKey($recent->id)->update(['updated_at' => now()->subDays(CartService::GUEST_CART_DAYS - 1)]);

    $this->artisan('model:prune', ['--model' => Cart::class])->assertSuccessful();

    expect(Cart::pluck('id')->sort()->values()->all())->toBe([$recent->id, $customer->id]);
});

it('touches the cart when it changes, so active guest carts are not pruned', function () {
    addToCart($this, $this->variant);
    $cart = Cart::query()->sole();
    Cart::query()->whereKey($cart->id)->update(['updated_at' => now()->subDays(40)]);

    addToCart($this, $this->cheapVariant);

    expect($cart->fresh()->updated_at->isToday())->toBeTrue();
});

describe('product page', function () {
    it('posts the selected variant to the cart', function () {
        $this->get('/product/dien-thoai-x')->assertOk()
            ->assertSee('action="'.url('/cart/items').'"', false)
            ->assertSee('name="variant_id" value="'.$this->variant->id.'"', false)
            ->assertSee('data-buy-now', false)
            ->assertSee('Mua ngay');

        $this->get('/en/product/phone-x')->assertSee('action="'.url('/en/cart/items').'"', false)->assertSee('Buy now');
    });

    it('enables the add-to-cart button only when the variant is in stock', function () {
        $this->get('/product/dien-thoai-x')->assertDontSee('data-add-to-cart disabled', false);

        $this->variant->update(['stock' => 0]);
        $this->get('/product/dien-thoai-x')->assertSee('data-add-to-cart disabled', false);
    });
});
