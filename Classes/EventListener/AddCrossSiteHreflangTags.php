<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\EventListener;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Event\ModifyHrefLangTagsEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;
use WEBcoast\CrossSiteHreflang\Hreflang\Alternate;
use WEBcoast\CrossSiteHreflang\Hreflang\AlternateResolver;

/**
 * Adds the related pages of other sites to the hreflang tags, after the core added the languages of the current site
 */
#[AsEventListener('webcoast/cross-site-hreflang', after: 'typo3-seo/hreflangGenerator')]
final class AddCrossSiteHreflangTags
{
    public function __construct(
        private readonly AlternateResolver $alternateResolver,
        private readonly Context $context,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(ModifyHrefLangTagsEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$site instanceof Site || !$pageInformation instanceof PageInformation) {
            return;
        }
        $pageRecord = $pageInformation->getPageRecord();
        // Same rules as the core: no alternates for pages, which are not indexed, have a canonical URL or are mounted
        if ((int)($pageRecord['no_index'] ?? 0) === 1 || !empty($pageRecord['canonical_link']) || $pageInformation->getMountPoint() !== '') {
            $this->applyXDefault($event, $site, []);
            return;
        }

        $pageId = $pageInformation->getId();
        $hrefLangs = $event->getHrefLangs();
        $alternates = $this->alternateResolver->resolve($pageId, $site, $this->context);
        [$accepted, $rejected] = $this->alternateResolver->removeConflicts(array_diff(array_keys($hrefLangs), ['x-default']), $alternates);
        foreach ($rejected as $alternate) {
            $this->logger->warning('hreflang "{hreflang}" of page {page} (site {site}) is not added to page {current}, because the code is used more than once', [
                'hreflang' => $alternate->hreflang,
                'page' => $alternate->pageId,
                'site' => $alternate->siteIdentifier,
                'current' => $pageId,
            ]);
        }

        $cacheDataCollector = $request->getAttribute('frontend.cache.collector');
        foreach ($alternates as $alternate) {
            // The tags of this page change, when the related page changes
            if ($cacheDataCollector instanceof CacheDataCollector) {
                $cacheDataCollector->addCacheTags(new CacheTag('pageId_' . $alternate->pageId));
            }
        }
        foreach ($accepted as $alternate) {
            $hrefLangs[$alternate->hreflang] = $alternate->url;
        }
        $event->setHrefLangs($hrefLangs);

        $this->applyXDefault($event, $site, $accepted);
    }

    /**
     * @param Alternate[] $alternates
     */
    private function applyXDefault(ModifyHrefLangTagsEvent $event, Site $site, array $alternates): void
    {
        $setting = trim((string)$site->getSettings()->get(CrossSiteHreflang::SETTING_X_DEFAULT, 'core'));
        if ($setting === '' || $setting === 'core') {
            return;
        }
        $hrefLangs = $event->getHrefLangs();
        unset($hrefLangs['x-default']);
        if ($setting !== 'none') {
            $url = null;
            if ($setting === $site->getIdentifier()) {
                $url = $hrefLangs[$site->getDefaultLanguage()->getHreflang()] ?? null;
            } else {
                foreach ($alternates as $alternate) {
                    if ($alternate->siteIdentifier === $setting && $alternate->isDefaultLanguage) {
                        $url = $alternate->url;
                        break;
                    }
                }
            }
            // Only if the page has alternates at all, like the core
            if ($url !== null && count($hrefLangs) > 1) {
                $hrefLangs['x-default'] = $url;
            }
        }
        $event->setHrefLangs($hrefLangs);
    }
}
