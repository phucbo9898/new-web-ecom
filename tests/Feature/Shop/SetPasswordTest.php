<?php

use App\Models\Order;
use App\Models\User;
use App\Support\OrderLinks;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->user = User::factory()->unverified()->create(['email' => 'guest@example.com', 'password' => null]);
});

/** A guest order placed with $email (no account attached). */
function guestOrder(string $email, ?int $userId = null): Order
{
    static $n = 0;
    $n++;

    return Order::query()->create([
        'code' => 'TS261214TEST'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'user_id' => $userId, 'payment_method' => 'cod',
        'subtotal' => 100_000, 'shipping_fee' => 0, 'total' => 100_000, 'customer_email' => $email,
        'shipping_name' => 'Khách', 'shipping_phone' => '0912345678', 'shipping_province' => 'TP. Hà Nội',
        'shipping_ward' => 'Phường Hoàn Kiếm', 'shipping_address_line' => '1 Tràng Tiền',
    ]);
}

it('shows the set-password form from the signed link', function () {
    $this->get(OrderLinks::setPassword($this->user))->assertOk()
        ->assertSee('Đặt mật khẩu')->assertSee('guest@example.com')->assertSee('data-set-password-form', false);
});

it('shows the form in English under /en', function () {
    $this->get(OrderLinks::setPassword($this->user, 'en'))->assertOk()->assertSee('Set your password');
});

it('keeps the link\'s expiry in the language switcher links', function () {
    $this->travelTo(now()->startOfMinute());
    $link = OrderLinks::setPassword($this->user);
    $this->travel(2)->days();

    $alternates = $this->get($link)->viewData('alternateUrls');

    parse_str(parse_url($alternates['en'], PHP_URL_QUERY), $query);
    parse_str(parse_url($link, PHP_URL_QUERY), $original);
    expect($query['expires'])->toBe($original['expires']);
    $this->get($alternates['en'])->assertOk()->assertSee('Set your password');
});

it('sets the password, verifies the email and attaches the guest orders placed with it', function () {
    $own = guestOrder('guest@example.com', $this->user->id);
    $earlier = guestOrder('guest@example.com');
    $someoneElse = guestOrder('other@example.com');

    $this->post(OrderLinks::setPassword($this->user), ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
        ->assertRedirect('/login')->assertSessionHas('status', 'Mật khẩu của bạn đã được đặt. Bạn có thể đăng nhập.');

    $user = $this->user->fresh();
    expect(Hash::check('new-password-123', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($own->fresh()->user_id)->toBe($user->id)
        ->and($earlier->fresh()->user_id)->toBe($user->id)
        ->and($someoneElse->fresh()->user_id)->toBeNull();
    $this->assertGuest('web');

    $this->post('/login', ['email' => 'guest@example.com', 'password' => 'new-password-123']);
    $this->assertAuthenticatedAs($user, 'web');
});

it('validates the password', function (array $input) {
    $link = OrderLinks::setPassword($this->user);

    $this->from($link)->post($link, $input)->assertRedirect($link)->assertSessionHasErrors('password');
    expect($this->user->fresh()->password)->toBeNull();
})->with([
    'missing' => [[]],
    'not confirmed' => [['password' => 'new-password-123', 'password_confirmation' => 'other-password']],
    'too short' => [['password' => 'abc', 'password_confirmation' => 'abc']],
]);

it('refuses an expired or tampered link', function () {
    $link = OrderLinks::setPassword($this->user);
    $other = User::factory()->create(['password' => null]);

    $this->get(str_replace('/'.$this->user->id.'?', '/'.$other->id.'?', $link))->assertForbidden();
    $this->get('/account/set-password/'.$this->user->id)->assertForbidden();

    $this->travel(OrderLinks::SET_PASSWORD_DAYS + 1)->days();
    $this->get($link)->assertForbidden();
    $this->post($link, ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])->assertForbidden();
    expect($this->user->fresh()->password)->toBeNull();
});

it('sends an account that already has a password to the login page', function () {
    $this->user->forceFill(['password' => 'existing-password'])->save();
    $link = OrderLinks::setPassword($this->user);

    $this->get($link)->assertRedirect('/login')->assertSessionHas('status');
    $this->post($link, ['password' => 'hijack-password-1', 'password_confirmation' => 'hijack-password-1'])->assertRedirect('/login');

    expect(Hash::check('existing-password', $this->user->fresh()->password))->toBeTrue();
});

it('never logs in an account without a password', function () {
    $this->post('/login', ['email' => 'guest@example.com', 'password' => ''])->assertSessionHasErrors();
    $this->post('/login', ['email' => 'guest@example.com', 'password' => 'anything'])->assertSessionHasErrors('email');

    $this->assertGuest('web');
});

it('attaches guest orders after a normal password reset too', function () {
    $order = guestOrder('guest@example.com');

    event(new PasswordReset($this->user));

    expect($order->fresh()->user_id)->toBe($this->user->id)->and($this->user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('lets an account without a password reset it through "forgot password"', function () {
    $token = Password::broker()->createToken($this->user);
    $order = guestOrder('guest@example.com');

    $this->post('/reset-password', [
        'token' => $token, 'email' => 'guest@example.com', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
    ])->assertRedirect('/login');

    expect(Hash::check('new-password-123', $this->user->fresh()->password))->toBeTrue()
        ->and($order->fresh()->user_id)->toBe($this->user->id);
});
