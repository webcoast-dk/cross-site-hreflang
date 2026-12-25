<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

final class FrontendTest extends AbstractCrossSiteHreflangTestCase
{
    private const EN = 'https://en.example.com/about';
    private const FR = 'https://en.example.com/fr/about';
    private const DE = 'https://de.example.com/ueber';
    private const DA = 'https://da.example.com/om';

    /**
     * @return array<string, string> URLs by hreflang code
     */
    private function hreflangs(string $url, ?InternalRequestContext $context = null): array
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url), $context);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"/', (string)$response->getBody(), $matches, PREG_SET_ORDER);
        $hreflangs = [];
        foreach ($matches as [, $hreflang, $href]) {
            $hreflangs[$hreflang] = $href;
        }
        ksort($hreflangs);

        return $hreflangs;
    }

    #[Test]
    public function withoutRelationsOnlyTheCoreLinksAreOutput(): void
    {
        self::assertSame(['en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN));
        // A site with one language gets no links at all
        self::assertSame([], $this->hreflangs(self::DE));
    }

    #[Test]
    public function relationsWorkInBothDirectionsAndIncludeTranslations(): void
    {
        $this->relate(102, 2);

        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DE));
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN));
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::FR));
    }

    #[Test]
    public function pagesRelatedThroughOtherPagesBelongToTheGroup(): void
    {
        $this->relate(2, 102);
        $this->relate(202, 102);

        self::assertSame(['da' => self::DA, 'de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DA));
    }

    #[Test]
    public function rootPagesAreNotRelatedAutomatically(): void
    {
        $this->relate(2, 102);

        self::assertSame([], $this->hreflangs('https://de.example.com/'));
    }

    #[Test]
    public function untranslatedLanguagesAreLeftOut(): void
    {
        $this->relate(4, 102);

        self::assertSame(['de' => self::DE, 'en' => 'https://en.example.com/untranslated'], $this->hreflangs(self::DE));
    }

    #[Test]
    public function hiddenNotIndexedAndCanonicalPagesAreLeftOut(): void
    {
        $this->relate(102, 2, 203, 204, 205);

        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DE));
    }

    #[Test]
    public function pagesWithoutIndexGetNoLinks(): void
    {
        $this->relate(204, 102);

        self::assertSame([], $this->hreflangs('https://da.example.com/noindex'));
    }

    #[Test]
    public function codesUsedTwiceAreLeftOut(): void
    {
        $this->relate(2, 102, 302);

        // Both German pages are dropped on the English page
        self::assertSame(['en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN));
        // The German page keeps its own code, the one of the other German page is dropped
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DE));
    }

    #[Test]
    public function xDefaultCanBeRemoved(): void
    {
        $this->writeSiteSettings('site-en', ['crossSiteHreflang' => ['xDefault' => 'none']]);
        $this->relate(2, 102);

        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::EN));
    }

    #[Test]
    public function xDefaultCanPointToAnotherSite(): void
    {
        $this->writeSiteSettings('site-de', ['crossSiteHreflang' => ['xDefault' => 'site-en']]);
        $this->writeSiteSettings('site-en', ['crossSiteHreflang' => ['xDefault' => 'site-en']]);
        $this->relate(2, 102);

        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::DE));
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::FR));
    }

    #[Test]
    public function changesOfRelatedPagesClearThePageCache(): void
    {
        $this->relate(102, 2);
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DE));

        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['hidden' => 1]]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $this->hreflangs(self::DE));
    }

    #[Test]
    public function workspacePreviewShowsTheRelationsOfTheWorkspace(): void
    {
        $connectionPool = $this->get(ConnectionPool::class);
        $connectionPool->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1102, 'pid' => 100, 'title' => 'Über uns', 'slug' => '/ueber', 'doktype' => 1,
            't3ver_oid' => 102, 't3ver_wsid' => 1, 'perms_userid' => 1, 'perms_user' => 31,
        ]);
        $this->relate(1102, 2);
        $workspace = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(1);

        self::assertSame([], $this->hreflangs(self::DE));
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR], $this->hreflangs(self::DE, $workspace));
        self::assertSame(['de' => self::DE, 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN, $workspace));
    }

    #[Test]
    public function pagesCreatedInTheWorkspaceAreLinkedInThePreview(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1103, 'pid' => 100, 'title' => 'Neu', 'slug' => '/neu', 'doktype' => 1,
            't3ver_oid' => 0, 't3ver_wsid' => 1, 't3ver_state' => 1, 'perms_userid' => 1, 'perms_user' => 31,
        ]);
        $this->relate(1103, 2);
        // The synchronisation creates a version of the other page with the relation back
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1002, 'pid' => 1, 'title' => 'About', 'slug' => '/about', 'doktype' => 1,
            't3ver_oid' => 2, 't3ver_wsid' => 1, 'perms_userid' => 1, 'perms_user' => 31,
        ]);
        $this->relate(1002, 1103);
        $workspace = (new InternalRequestContext())->withBackendUserId(1)->withWorkspaceId(1);

        self::assertSame(['en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN));
        self::assertSame(['de' => 'https://de.example.com/neu', 'en' => self::EN, 'fr' => self::FR, 'x-default' => self::EN], $this->hreflangs(self::EN, $workspace));
        self::assertSame(['de' => 'https://de.example.com/neu', 'en' => self::EN, 'fr' => self::FR], $this->hreflangs('https://de.example.com/neu', $workspace));
    }
}
