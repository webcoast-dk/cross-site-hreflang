<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;

final class FormTest extends AbstractCrossSiteHreflangTestCase
{
    private function render(int $pageId): string
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://en.example.com/typo3/'))->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $result = $this->get(NodeFactory::class)->create([
            'renderType' => 'crossSiteHreflangRelatedPages',
            'tableName' => 'pages',
            'fieldName' => CrossSiteHreflang::INFO_FIELD,
            'databaseRow' => ['uid' => $pageId, 't3ver_oid' => 0],
            'parameterArray' => ['fieldConf' => $GLOBALS['TCA']['pages']['columns'][CrossSiteHreflang::INFO_FIELD]],
            'processedTca' => $GLOBALS['TCA']['pages'],
            'request' => $GLOBALS['TYPO3_REQUEST'],
        ])->render();

        return $result['html'];
    }

    #[Test]
    public function pagesWithoutRelationsShowAMessage(): void
    {
        self::assertStringContainsString('not linked with pages of other sites', $this->render(2));
    }

    #[Test]
    public function theGroupIsShownWithAllLinksAndProblems(): void
    {
        $this->relate(2, 102, 203, 302, 4);
        $html = $this->render(2);

        self::assertStringContainsString('https://en.example.com/fr/about', $html);
        // Hidden page
        self::assertStringContainsString('not available', $html);
        // Two German pages
        self::assertStringContainsString('https://de.example.com/ueber<br><em>Not output: the code is used by more than one page.</em>', $html);
        // Page of the same site
        self::assertStringContainsString('Untranslated [4]', $html);
        self::assertStringContainsString('Ignored: the page belongs to the same site as this page.', $html);
    }
}
