<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

/** What the shop's warranty lookup tells a customer about one IMEI/serial. */
enum WarrantyStatus: string
{
    /** Sold, and the warranty has not ended yet. */
    case Active = 'active';
    /** Sold, and the warranty has ended. */
    case Expired = 'expired';
    /** Sold without a warranty (0 months). */
    case None = 'none';
    /** Not sold to a customer yet (in stock, reserved for an order, or defective in the warehouse). */
    case NotActivated = 'not_activated';
    /** Returned to the store: the warranty no longer applies to this unit. */
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Under warranty'),
            self::Expired => __('Warranty expired'),
            self::None => __('No warranty'),
            self::NotActivated => __('Warranty not activated'),
            self::Void => __('Warranty no longer valid'),
        };
    }

    public static function forSerial(SerialStatus $serial, ?\DateTimeInterface $expiresAt, bool $hasWarranty): self
    {
        return match ($serial) {
            SerialStatus::InStock, SerialStatus::Reserved, SerialStatus::Defective => self::NotActivated,
            SerialStatus::Returned => self::Void,
            SerialStatus::Sold => match (true) {
                ! $hasWarranty => self::None,
                $expiresAt === null => self::NotActivated, // sold, but the sale date is not recorded yet
                $expiresAt > Carbon::now() => self::Active,
                default => self::Expired,
            },
        };
    }
}
