<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Hreflang;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WEBcoast\CrossSiteHreflang\Relation\RelationRepository;

/**
 * Finds the alternates of a page on other sites: all pages related to it, in every language of their site in which
 * they are available.
 */
class AlternateResolver
{
    /**
     * Page types, which can't be the target of a hreflang link (link, shortcut, backend section, mount point,
     * spacer, folder, recycler)
     */
    protected const EXCLUDED_DOKTYPES = [3, 4, 6, 7, 199, 254, 255];

    public function __construct(
        protected readonly RelationRepository $relationRepository,
        protected readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @return Alternate[]
     */
    public function resolve(int $pageId, Site $currentSite, Context $context): array
    {
        $workspaceId = (int)$context->getPropertyFromAspect('workspace', 'id', 0);
        $alternates = [];
        foreach ($this->relationRepository->findGroup($pageId, $workspaceId) as $relatedPageId) {
            $site = $this->findSite($relatedPageId);
            // Languages of the current site are handled by the core
            if ($site === null || $site->getIdentifier() === $currentSite->getIdentifier()) {
                continue;
            }
            foreach ($site->getLanguages() as $language) {
                $alternate = $this->resolveAlternate($relatedPageId, $site, $language, $context);
                if ($alternate !== null) {
                    $alternates[] = $alternate;
                }
            }
        }

        return $alternates;
    }

    public function findSite(int $pageId): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed> The page in the language, empty if it isn't available in that language
     */
    public function getPageInLanguage(int $pageId, SiteLanguage $language, Context $context): array
    {
        $languageContext = clone $context;
        $languageContext->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($language));
        $page = GeneralUtility::makeInstance(PageRepository::class, $languageContext)->getPage($pageId);
        // An overlay was requested, but there is no translation
        if ($page === [] || ($language->getLanguageId() > 0 && !isset($page['_LOCALIZED_UID']))) {
            return [];
        }

        return $page;
    }

    public function resolveAlternate(int $pageId, Site $site, SiteLanguage $language, Context $context): ?Alternate
    {
        $hreflang = $language->getHreflang();
        $page = $this->getPageInLanguage($pageId, $language, $context);
        if ($hreflang === ''
            || $page === []
            || in_array((int)$page['doktype'], self::EXCLUDED_DOKTYPES, true)
            || (int)($page['no_index'] ?? 0) === 1
            || !empty($page['canonical_link'])
        ) {
            return null;
        }

        return new Alternate(
            $pageId,
            $site->getIdentifier(),
            $language->getLanguageId(),
            $language->getLanguageId() === $site->getDefaultLanguage()->getLanguageId(),
            $hreflang,
            (string)$site->getRouter()->generateUri($pageId, ['_language' => $language]),
        );
    }

    /**
     * Removes alternates with a hreflang code, which is already used by the current site or by more than one
     * other page: search engines can't tell, which of them is meant.
     *
     * @param string[] $usedHreflangs Codes of the current site
     * @param Alternate[] $alternates
     * @return array{0: Alternate[], 1: Alternate[]} Accepted and rejected alternates
     */
    public function removeConflicts(array $usedHreflangs, array $alternates): array
    {
        $pagesByHreflang = [];
        foreach ($alternates as $alternate) {
            $pagesByHreflang[strtolower($alternate->hreflang)][$alternate->pageId] = true;
        }
        $used = array_flip(array_map('strtolower', $usedHreflangs));
        $accepted = $rejected = [];
        foreach ($alternates as $alternate) {
            $code = strtolower($alternate->hreflang);
            if (isset($used[$code]) || count($pagesByHreflang[$code]) > 1) {
                $rejected[] = $alternate;
            } else {
                $accepted[] = $alternate;
            }
        }

        return [$accepted, $rejected];
    }
}
