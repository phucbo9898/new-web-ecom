<?php

use App\Models\Address;
use App\Models\User;
use App\Services\AddressService;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function addressData(array $overrides = []): array
{
    return [
        'recipient_name' => 'Nguyễn Văn A',
        'phone' => '0901 234 567',
        'province' => 'TP. Hồ Chí Minh',
        'ward' => 'Phường Sài Gòn',
        'address_line' => '123 Lê Lợi',
        ...$overrides,
    ];
}

describe('access', function () {
    it('sends guests to the login page of their language', function (string $method, string $uri, string $login) {
        $this->call($method, $uri)->assertRedirect($login);
    })->with([
        ['GET', '/account/addresses', '/login'],
        ['GET', '/account/addresses/create', '/login'],
        ['POST', '/account/addresses', '/login'],
        ['GET', '/en/account/addresses', '/en/login'],
    ]);

    it('answers 404 for another customer\'s address', function (string $method, string $suffix) {
        $foreign = Address::factory()->create(['is_default' => true]);

        $this->actingAs($this->user)->call($method, "/account/addresses/{$foreign->id}{$suffix}", addressData())->assertNotFound();
        expect($foreign->fresh())->not->toBeNull()->recipient_name->not->toBe('Nguyễn Văn A');
    })->with([
        ['GET', '/edit'],
        ['PUT', ''],
        ['POST', '/default'],
        ['DELETE', ''],
    ]);
});

describe('list', function () {
    it('shows only the customer\'s addresses, the default first', function () {
        $old = Address::factory()->for($this->user)->create(['recipient_name' => 'Người cũ']);
        $default = Address::factory()->for($this->user)->create(['recipient_name' => 'Người mặc định', 'is_default' => true]);
        $new = Address::factory()->for($this->user)->create(['recipient_name' => 'Người mới']);
        Address::factory()->create(['recipient_name' => 'Người lạ']);

        $this->actingAs($this->user)->get('/account/addresses')->assertOk()
            ->assertSeeInOrder(['Người mặc định', 'Mặc định', 'Người mới', 'Người cũ'])
            ->assertDontSee('Người lạ');
    });

    it('shows an empty state', function () {
        $this->actingAs($this->user)->get('/account/addresses')->assertOk()->assertSee('Bạn chưa lưu địa chỉ nào.');
    });

    it('shows the English page', function () {
        Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->get('/en/account/addresses')->assertOk()
            ->assertSee('Address book')->assertSee('Default')
            ->assertSee('href="'.url('/en/account/addresses/create').'"', false);
    });

    it('links the address book from the account page', function () {
        Address::factory()->for($this->user)->create(['is_default' => true, 'address_line' => '9 Đồng Khởi']);

        $this->actingAs($this->user)->get('/account')->assertOk()
            ->assertSee('href="'.url('/account/addresses').'"', false)
            ->assertSee('9 Đồng Khởi');
    });
});

describe('adding', function () {
    it('saves the first address as the default, with the phone normalized', function () {
        $this->actingAs($this->user)->get('/account/addresses/create')->assertOk()->assertSee('TP. Hồ Chí Minh');

        $this->actingAs($this->user)->post('/account/addresses', addressData(['phone' => '+84 901 234 567']))
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('status', 'Đã thêm địa chỉ.');

        $address = $this->user->addresses()->sole();
        expect($address->only(['recipient_name', 'phone', 'province', 'district', 'ward', 'address_line', 'is_default']))->toBe([
            'recipient_name' => 'Nguyễn Văn A', 'phone' => '0901234567', 'province' => 'TP. Hồ Chí Minh', 'district' => null,
            'ward' => 'Phường Sài Gòn', 'address_line' => '123 Lê Lợi', 'is_default' => true,
        ]);
    });

    it('keeps the current default unless asked', function () {
        $default = Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->post('/account/addresses', addressData(['is_default' => '0']));

        expect($default->fresh()->is_default)->toBeTrue()
            ->and($this->user->addresses()->where('is_default', true)->count())->toBe(1);
    });

    it('moves the default to a new address marked as default', function () {
        $default = Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->post('/account/addresses', addressData(['is_default' => '1']));

        expect($default->fresh()->is_default)->toBeFalse()
            ->and($this->user->addresses()->where('is_default', true)->sole()->address_line)->toBe('123 Lê Lợi');
    });

    it('rejects invalid input', function (array $overrides, string $field) {
        $this->actingAs($this->user)->from('/account/addresses/create')
            ->post('/account/addresses', addressData($overrides))
            ->assertRedirect('/account/addresses/create')
            ->assertSessionHasErrors($field);

        expect($this->user->addresses()->count())->toBe(0);
    })->with([
        'no recipient' => [['recipient_name' => ''], 'recipient_name'],
        'recipient too long' => [['recipient_name' => str_repeat('a', 101)], 'recipient_name'],
        'no phone' => [['phone' => ''], 'phone'],
        'phone too short' => [['phone' => '090123'], 'phone'],
        'phone with letters' => [['phone' => '09o1234567'], 'phone'],
        'foreign phone' => [['phone' => '+1 202 555 0101'], 'phone'],
        'no province' => [['province' => ''], 'province'],
        'unknown province' => [['province' => 'Quận 1'], 'province'],
        'old province name' => [['province' => 'Bình Dương'], 'province'],
        'no ward' => [['ward' => ''], 'ward'],
        'ward too long' => [['ward' => str_repeat('a', 101)], 'ward'],
        'no street' => [['address_line' => ''], 'address_line'],
        'street too long' => [['address_line' => str_repeat('a', 256)], 'address_line'],
    ]);

    it('explains an invalid phone number', function () {
        $this->actingAs($this->user)->post('/account/addresses', addressData(['phone' => '123']))
            ->assertSessionHasErrors(['phone' => 'Vui lòng nhập số điện thoại Việt Nam hợp lệ.']);
    });

    it('stops at the maximum number of addresses', function () {
        Address::factory()->for($this->user)->count(AddressService::MAX_PER_USER)->create();

        $this->actingAs($this->user)->get('/account/addresses')->assertDontSee('data-add-address', false);
        $this->actingAs($this->user)->get('/account/addresses/create')->assertRedirect('/account/addresses');
        $this->actingAs($this->user)->post('/account/addresses', addressData())
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('error', 'Bạn chỉ lưu được tối đa 10 địa chỉ. Hãy xoá bớt để thêm địa chỉ mới.');

        expect($this->user->addresses()->count())->toBe(AddressService::MAX_PER_USER);
    });

    it('allows one below the maximum', function () {
        Address::factory()->for($this->user)->count(AddressService::MAX_PER_USER - 1)->create();

        $this->actingAs($this->user)->post('/account/addresses', addressData())->assertSessionHasNoErrors();
        expect($this->user->addresses()->count())->toBe(AddressService::MAX_PER_USER);
    });
});

describe('editing', function () {
    it('updates an address', function () {
        $address = Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->get("/account/addresses/{$address->id}/edit")->assertOk()->assertSee($address->address_line);

        $this->actingAs($this->user)->put("/account/addresses/{$address->id}", addressData(['province' => 'TP. Hà Nội', 'ward' => 'Phường Hoàn Kiếm']))
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('status', 'Đã cập nhật địa chỉ.');

        expect($address->fresh())->province->toBe('TP. Hà Nội')->ward->toBe('Phường Hoàn Kiếm')->is_default->toBeTrue();
    });

    it('keeps the default when the default address is saved unticked', function () {
        $address = Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->put("/account/addresses/{$address->id}", addressData(['is_default' => '0']));

        expect($address->fresh()->is_default)->toBeTrue();
    });

    it('clears the district of an address saved before the 2025 reform when it is edited', function () {
        $address = Address::factory()->for($this->user)->create(['district' => 'Quận 1']);
        expect($address->fullAddress())->toContain('Quận 1');

        $this->actingAs($this->user)->put("/account/addresses/{$address->id}", addressData(['province' => 'TP. Hà Nội']));

        expect($address->fresh())->district->toBeNull()
            ->and($address->fresh()->fullAddress())->toBe('123 Lê Lợi, Phường Sài Gòn, TP. Hà Nội');
    });

    it('sets another address as the default', function () {
        $first = Address::factory()->for($this->user)->create(['is_default' => true]);
        $second = Address::factory()->for($this->user)->create();

        $this->actingAs($this->user)->post("/account/addresses/{$second->id}/default")
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('status', 'Đã đổi địa chỉ mặc định.');

        expect($first->fresh()->is_default)->toBeFalse()->and($second->fresh()->is_default)->toBeTrue();
    });

    it('does not touch other customers\' defaults', function () {
        $mine = Address::factory()->for($this->user)->create();
        $theirs = Address::factory()->create(['is_default' => true]);

        $this->actingAs($this->user)->post("/account/addresses/{$mine->id}/default");

        expect($theirs->fresh()->is_default)->toBeTrue();
    });
});

describe('deleting', function () {
    it('deletes an address', function () {
        $default = Address::factory()->for($this->user)->create(['is_default' => true]);
        $other = Address::factory()->for($this->user)->create();

        $this->actingAs($this->user)->delete("/account/addresses/{$other->id}")
            ->assertRedirect('/account/addresses')
            ->assertSessionHas('status', 'Đã xoá địa chỉ.');

        expect(Address::find($other->id))->toBeNull()->and($default->fresh()->is_default)->toBeTrue();
    });

    it('promotes the newest remaining address when the default is deleted', function () {
        $default = Address::factory()->for($this->user)->create(['is_default' => true]);
        $older = Address::factory()->for($this->user)->create();
        $newer = Address::factory()->for($this->user)->create();

        $this->actingAs($this->user)->delete("/account/addresses/{$default->id}");

        expect($newer->fresh()->is_default)->toBeTrue()->and($older->fresh()->is_default)->toBeFalse();
    });

    it('leaves no default when the last address is deleted', function () {
        $only = Address::factory()->for($this->user)->create(['is_default' => true]);

        $this->actingAs($this->user)->delete("/account/addresses/{$only->id}");

        expect($this->user->addresses()->count())->toBe(0);
    });
});
