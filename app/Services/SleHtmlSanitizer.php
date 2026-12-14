<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitizes HTML fetched from the external NORMAN SLE page before it is
 * parsed, stored or rendered, so scripts of that site never run on our domain.
 */
class SleHtmlSanitizer
{
    private const MAX_INPUT_LENGTH = 5_000_000;

    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto', 'ftp'])
            ->allowMediaSchemes(['https', 'http', 'data'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withMaxInputLength(self::MAX_INPUT_LENGTH);

        foreach (['class', 'id', 'name', 'style', 'colspan', 'rowspan', 'target', 'rel', 'align', 'valign', 'width', 'height', 'border'] as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(string $html): string
    {
        return $this->sanitizer->sanitize($html);
    }
}
