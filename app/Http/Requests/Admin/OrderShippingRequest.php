<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Shop\AddressRequest;

/** Staff correcting an order's shipping details: the same fields and rules as the shop's address form. */
class OrderShippingRequest extends AddressRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return collect(parent::rules())->except('is_default')->all();
    }
}
