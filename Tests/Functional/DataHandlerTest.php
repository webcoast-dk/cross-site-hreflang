<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;
use WEBcoast\CrossSiteHreflang\Relation\RelationRepository;

final class DataHandlerTest extends AbstractCrossSiteHreflangTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;

    private function setUpUser(int $uid, int $workspaceId = 0): void
    {
        $backendUser = $this->setUpBackendUser($uid);
        if ($workspaceId > 0) {
            $backendUser->setWorkspace($workspaceId);
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    /**
     * @return string[] Errors of the DataHandler
     */
    private function process(array $data = [], array $commands = []): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        return $dataHandler->errorLog;
    }

    private function setRelations(int $pageId, string $value): array
    {
        return $this->process(['pages' => [$pageId => [CrossSiteHreflang::FIELD => $value]]]);
    }

    private function outgoing(int $pageId, int $workspaceId = 0): array
    {
        return $this->get(RelationRepository::class)->findOutgoing($pageId, $workspaceId);
    }

    #[Test]
    public function addedPagesGetTheRelationBack(): void
    {
        $this->setUpUser(self::ADMIN);

        self::assertSame([], $this->setRelations(2, 'pages_102,202'));
        self::assertSame([102, 202], $this->outgoing(2));
        self::assertSame([2], $this->outgoing(102));
        self::assertSame([2], $this->outgoing(202));
    }

    #[Test]
    public function existingRelationsOfTheOtherPageAreKept(): void
    {
        $this->relate(102, 202);
        $this->relate(202, 102);
        $this->setUpUser(self::ADMIN);

        self::assertSame([], $this->setRelations(2, '102'));
        self::assertSame([202, 2], $this->outgoing(102));
    }

    #[Test]
    public function removedPagesLoseTheRelation(): void
    {
        $this->setUpUser(self::ADMIN);
        $this->setRelations(2, '102,202');

        self::assertSame([], $this->setRelations(2, '202'));
        self::assertSame([202], $this->outgoing(2));
        self::assertSame([], $this->outgoing(102));
        self::assertSame([2], $this->outgoing(202));
    }

    #[Test]
    public function relationsCanBeChangedFromTheOtherSide(): void
    {
        $this->setUpUser(self::ADMIN);
        $this->setRelations(2, '102');

        self::assertSame([], $this->setRelations(102, ''));
        self::assertSame([], $this->outgoing(2));
    }

    #[Test]
    public function aPageIsNotRelatedToItself(): void
    {
        $this->setUpUser(self::ADMIN);
        $this->setRelations(2, '2,102');

        self::assertSame([102], $this->outgoing(2));
    }

    #[Test]
    public function editorsNeedPermissionForAllChangedPages(): void
    {
        $this->setUpUser(self::EDITOR);

        $errors = $this->setRelations(2, '102');
        self::assertCount(1, $errors, implode(LF, $errors));
        self::assertStringContainsString('102', $errors[0]);
        self::assertSame([], $this->outgoing(2));
        self::assertSame([], $this->outgoing(102));
    }

    #[Test]
    public function editorsCanChangeRelationsBetweenTheirPages(): void
    {
        $this->setUpUser(self::EDITOR);

        self::assertSame([], $this->setRelations(2, '4'));
        self::assertSame([2], $this->outgoing(4));
    }

    #[Test]
    public function changesInAWorkspaceStayInTheWorkspace(): void
    {
        $this->setUpUser(self::ADMIN, 1);

        self::assertSame([], $this->setRelations(2, '102'));
        self::assertSame([], $this->outgoing(2));
        self::assertSame([], $this->outgoing(102));
        self::assertSame([102], $this->outgoing(2, 1));
        self::assertSame([2], $this->outgoing(102, 1));
    }

    #[Test]
    public function copiesDontBelongToTheGroupOfTheOriginal(): void
    {
        $this->setUpUser(self::ADMIN);
        $this->setRelations(2, '102');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['pages' => [2 => ['copy' => 1]]]);
        $dataHandler->process_cmdmap();
        $copyId = (int)$dataHandler->copyMappingArray['pages'][2];

        self::assertGreaterThan(0, $copyId);
        self::assertSame([], $this->outgoing($copyId));
        self::assertSame([2], $this->outgoing(102));
    }
}
