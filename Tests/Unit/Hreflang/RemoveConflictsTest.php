<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Tests\Unit\Hreflang;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use WEBcoast\CrossSiteHreflang\Hreflang\Alternate;
use WEBcoast\CrossSiteHreflang\Hreflang\AlternateResolver;
use WEBcoast\CrossSiteHreflang\Relation\RelationRepository;

final class RemoveConflictsTest extends UnitTestCase
{
    private function resolver(): AlternateResolver
    {
        return new AlternateResolver($this->createMock(RelationRepository::class), $this->createMock(SiteFinder::class));
    }

    private function alternate(int $pageId, string $hreflang, int $languageId = 0): Alternate
    {
        return new Alternate($pageId, 'site-' . $pageId, $languageId, $languageId === 0, $hreflang, 'https://example.com/' . $pageId . '/' . $hreflang);
    }

    #[Test]
    public function alternatesWithUniqueCodesAreAccepted(): void
    {
        $alternates = [$this->alternate(2, 'en'), $this->alternate(2, 'fr', 1), $this->alternate(3, 'da')];

        self::assertSame([$alternates, []], $this->resolver()->removeConflicts(['de'], $alternates));
    }

    #[Test]
    public function codesOfTheCurrentSiteWin(): void
    {
        $en = $this->alternate(2, 'en');
        $de = $this->alternate(3, 'DE');

        self::assertSame([[$en], [$de]], $this->resolver()->removeConflicts(['de', 'x-default'], [$en, $de]));
    }

    #[Test]
    public function codesUsedByTwoOtherPagesAreRejectedForBoth(): void
    {
        $en = $this->alternate(2, 'en');
        $de1 = $this->alternate(3, 'de');
        $de2 = $this->alternate(4, 'de');

        self::assertSame([[$en], [$de1, $de2]], $this->resolver()->removeConflicts(['da'], [$en, $de1, $de2]));
    }
}
