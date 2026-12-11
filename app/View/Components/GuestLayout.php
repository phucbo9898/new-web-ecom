<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/** Centered card layout for the shop's auth pages (login, register, password reset). */
class GuestLayout extends Component
{
    public function __construct(public ?string $title = null) {}

    public function render(): View
    {
        return view('layouts.guest');
    }
}
