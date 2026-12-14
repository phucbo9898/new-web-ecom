<?php

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A customer's address book. A customer with addresses always has exactly one default:
 * the first address becomes it, and deleting the default promotes the newest remaining one.
 */
class AddressService
{
    public const MAX_PER_USER = 10;

    public function canAdd(User $user): bool
    {
        return $user->addresses()->count() < self::MAX_PER_USER;
    }

    /** @param array<string, mixed> $data validated fields; is_default optional */
    public function create(User $user, array $data): Address
    {
        return DB::transaction(function () use ($user, $data) {
            $makeDefault = ! empty($data['is_default']) || ! $user->addresses()->where('is_default', true)->exists();
            $address = $user->addresses()->create([...$data, 'is_default' => false]);

            return $makeDefault ? $this->makeDefault($address) : $address;
        });
    }

    /**
     * Unticking "default" on the default address is ignored: pick another default instead.
     * The district of an address saved before the 2025 reform is cleared (the form has no district).
     */
    public function update(Address $address, array $data): Address
    {
        return DB::transaction(function () use ($address, $data) {
            $address->update([...$data, 'district' => null, 'is_default' => $address->is_default]);

            return ! empty($data['is_default']) ? $this->makeDefault($address) : $address;
        });
    }

    public function makeDefault(Address $address): Address
    {
        DB::transaction(function () use ($address) {
            Address::query()->where('user_id', $address->user_id)->whereKeyNot($address->id)->update(['is_default' => false]);
            $address->forceFill(['is_default' => true])->save();
        });

        return $address;
    }

    public function delete(Address $address): void
    {
        DB::transaction(function () use ($address) {
            $address->delete();

            if ($address->is_default) {
                $next = Address::query()->where('user_id', $address->user_id)->latest('id')->first();
                $next?->forceFill(['is_default' => true])->save();
            }
        });
    }
}
