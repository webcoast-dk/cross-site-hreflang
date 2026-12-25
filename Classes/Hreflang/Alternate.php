<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Hreflang;

/**
 * A page of another site in one of the languages of that site
 */
final class Alternate
{
    public function __construct(
        public readonly int $pageId,
        public readonly string $siteIdentifier,
        public readonly int $languageId,
        public readonly bool $isDefaultLanguage,
        public readonly string $hreflang,
        public readonly string $url,
    ) {}
}
