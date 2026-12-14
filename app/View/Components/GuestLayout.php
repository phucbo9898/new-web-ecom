<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/** Centered card layout for the shop's auth pages (login, register, password reset). */
class GuestLayout extends Component
{
    /** @param  array<string, string>|null  $alternateUrls  locale => URL, for pages whose URL can't be rebuilt (signed links) */
    public function __construct(public ?string $title = null, public ?array $alternateUrls = null) {}

    public function render(): View
    {
        return view('layouts.guest');
    }
}
