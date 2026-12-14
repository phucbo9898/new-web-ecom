<?php

use App\Support\Html;

it('keeps safe formatting', function () {
    $html = '<h2>Title</h2><p>Text <strong>bold</strong> <em>italic</em></p><ul><li>One</li></ul><table><tr><td>Cell</td></tr></table>';

    expect(Html::sanitize($html))
        ->toContain('<h2>Title</h2>', '<strong>bold</strong>', '<em>italic</em>', '<li>One</li>', '<td>Cell</td>');
});

it('removes scripts, styles and event handlers', function () {
    $clean = Html::sanitize('<p onclick="x()" style="color:red">Hi</p><script>alert(1)</script><style>p{}</style><img src="https://a.test/i.png" onerror="alert(2)"><iframe src="https://evil.test"></iframe>');

    expect($clean)->toContain('<p>Hi</p>', 'src="https://a.test/i.png"')
        ->not->toContain('<script', 'alert', 'onclick', 'onerror', 'style', '<iframe');
});

it('drops javascript and data URLs but keeps web, relative and mailto links', function () {
    $clean = Html::sanitize('<a href="javascript:alert(1)">a</a><a href="https://shop.test">b</a><a href="/products">c</a><a href="mailto:hi@shop.test">d</a><img src="data:image/png;base64,AAAA">');

    expect($clean)->toContain('href="https://shop.test"', 'href="/products"', 'href="mailto:hi', 'rel="noopener noreferrer nofollow"')
        ->not->toContain('javascript:', 'data:image');
});

it('returns an empty string for empty input', function (?string $input) {
    expect(Html::sanitize($input))->toBe('');
})->with([null, '', '   ']);
