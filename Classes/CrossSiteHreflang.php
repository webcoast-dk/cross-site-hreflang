<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang;

/**
 * Names shared by the extension
 */
final class CrossSiteHreflang
{
    /**
     * Field of the pages, which holds the pages of the other sites (MM relation)
     */
    public const FIELD = 'tx_crosssitehreflang_pages';

    /**
     * Field without database column, which shows the resulting group in the backend
     */
    public const INFO_FIELD = 'tx_crosssitehreflang_info';

    public const MM_TABLE = 'tx_crosssitehreflang_pages_mm';

    /**
     * Site setting for the "x-default" link: "core" (keep the core behaviour), "none" or a site identifier
     */
    public const SETTING_X_DEFAULT = 'crossSiteHreflang.xDefault';
}
