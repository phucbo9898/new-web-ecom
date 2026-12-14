<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/** Shop layout: header (search, language switcher, cart, account), content, footer. */
class AppLayout extends Component
{
    public function __construct(
        public ?string $title = null,
        public ?string $metaDescription = null,
        /** Per-locale URLs of this page when its parameters are translated (e.g. product slugs). */
        public ?array $alternateUrls = null,
        /** Keep the page out of search engines (search results, filtered listings). */
        public bool $noindex = false,
    ) {}

    public function render(): View
    {
        return view('layouts.app');
    }
}
