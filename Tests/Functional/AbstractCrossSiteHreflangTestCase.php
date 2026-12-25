<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Tests\Functional;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;

/**
 * Four sites: "en" with a French translation, "de", "da" and "at" (also German, for conflicts)
 */
abstract class AbstractCrossSiteHreflangTestCase extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-seo', 'typo3/cms-workspaces'];

    protected array $testExtensionsToLoad = ['webcoast/cross-site-hreflang'];

    protected const SITES = [
        'site-en' => [1, 'https://en.example.com/', ['en', 'fr']],
        'site-de' => [100, 'https://de.example.com/', ['de']],
        'site-da' => [200, 'https://da.example.com/', ['da']],
        'site-at' => [300, 'https://at.example.com/', ['de']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        foreach (self::SITES as $identifier => [$rootPageId, $base, $hreflangs]) {
            $languages = [];
            foreach ($hreflangs as $languageId => $hreflang) {
                $languages[] = [
                    'languageId' => $languageId,
                    'title' => $hreflang,
                    'navigationTitle' => $hreflang,
                    'base' => $languageId === 0 ? '/' : '/' . $hreflang . '/',
                    'locale' => $hreflang . '_' . strtoupper($hreflang === 'en' ? 'gb' : $hreflang) . '.UTF-8',
                    'hreflang' => $hreflang,
                    'flag' => 'global',
                    'fallbackType' => 'strict',
                ];
            }
            $this->get(SiteWriter::class)->write($identifier, [
                'rootPageId' => $rootPageId,
                'base' => $base,
                'languages' => $languages,
                'dependencies' => ['webcoast/cross-site-hreflang'],
            ]);
            $this->setUpFrontendRootPage($rootPageId, ['setup' => ['EXT:cross_site_hreflang/Tests/Functional/Fixtures/page.typoscript']]);
            // The instance is shared by the tests of a class, so settings of a previous test are reset
            $this->writeSiteSettings($identifier, []);
        }
    }

    protected function writeSiteSettings(string $identifier, array $settings): void
    {
        $this->get(SiteWriter::class)->writeSettings($identifier, $settings);
        $this->get(CacheManager::class)->flushCaches();
    }

    /**
     * Inserts relations as stored by the DataHandler: only in one direction, if not given otherwise
     */
    protected function relate(int $pageId, int ...$relatedPageIds): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable(CrossSiteHreflang::MM_TABLE);
        foreach (array_values($relatedPageIds) as $sorting => $relatedPageId) {
            $connection->insert(CrossSiteHreflang::MM_TABLE, ['uid_local' => $pageId, 'uid_foreign' => $relatedPageId, 'sorting' => $sorting + 1]);
        }
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', [CrossSiteHreflang::FIELD => count($relatedPageIds)], ['uid' => $pageId]);
    }
}
