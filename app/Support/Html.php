<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Rendering HTML entered in the admin (product descriptions) safely in the shop. */
class Html
{
    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * Keeps formatting (paragraphs, headings, lists, tables, links, images) and drops
     * scripts, styles, event handlers and javascript:/data: URLs.
     */
    public static function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
                ->allowRelativeLinks()
                ->allowMediaSchemes(['http', 'https'])
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->withMaxInputLength(200_000)
        );

        return self::$sanitizer->sanitize($html);
    }
}
