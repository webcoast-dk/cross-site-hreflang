<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Relation;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;

/**
 * Reads the relations between pages.
 *
 * Relations are undirected: a page is related to the pages in its own field and to the pages, which have it in
 * their field. All uids are live uids of default language pages. In a workspace, the relations of a page, which has
 * a workspace version, are read from that version.
 */
class RelationRepository
{
    /**
     * Limit for the number of pages in a group, to prevent huge groups from slowing down the rendering
     */
    public const MAX_GROUP_SIZE = 100;

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @return int[] Uids of the pages in the field of the page (in their sorting order)
     */
    public function findOutgoing(int $pageId, int $workspaceId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(CrossSiteHreflang::MM_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('p.uid', 'p.t3ver_oid', 'p.t3ver_wsid')
            ->from(CrossSiteHreflang::MM_TABLE, 'mm')
            ->join('mm', 'pages', 'p', $queryBuilder->expr()->eq('p.uid', $queryBuilder->quoteIdentifier('mm.uid_foreign')))
            ->where(
                $queryBuilder->expr()->eq('mm.uid_local', $queryBuilder->createNamedParameter($this->getVersionId($pageId, $workspaceId), Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('p.deleted', 0),
                $queryBuilder->expr()->eq('p.sys_language_uid', 0)
            )
            ->orderBy('mm.sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        $pageIds = [];
        foreach ($rows as $row) {
            // In a workspace, relations to pages with a workspace version point to the version
            $liveId = $this->toLiveId($row, $workspaceId);
            if ($liveId !== null && $liveId !== $pageId) {
                $pageIds[] = $liveId;
            }
        }

        return array_values(array_unique($pageIds));
    }

    /**
     * @return int[] Uids of the pages, which have the page in their field
     */
    public function findIncoming(int $pageId, int $workspaceId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(CrossSiteHreflang::MM_TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('p.uid', 'p.t3ver_oid', 'p.t3ver_wsid')
            ->from(CrossSiteHreflang::MM_TABLE, 'mm')
            ->join('mm', 'pages', 'p', $queryBuilder->expr()->eq('p.uid', $queryBuilder->quoteIdentifier('mm.uid_local')))
            ->where(
                $queryBuilder->expr()->in('mm.uid_foreign', $queryBuilder->createNamedParameter(array_unique([$pageId, $this->getVersionId($pageId, $workspaceId)]), Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('p.deleted', 0),
                $queryBuilder->expr()->eq('p.sys_language_uid', 0)
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $pageIds = [];
        foreach ($rows as $row) {
            $liveId = $this->toLiveId($row, $workspaceId);
            if ($liveId === null || $liveId === $pageId) {
                continue;
            }
            if ((int)$row['t3ver_oid'] === 0 && $this->getVersionId($liveId, $workspaceId) !== $liveId) {
                // The relations of the live page are replaced by its workspace version
                continue;
            }
            $pageIds[] = $liveId;
        }

        return array_values(array_unique($pageIds));
    }

    /**
     * @param array{uid: int|string, t3ver_oid: int|string, t3ver_wsid: int|string} $row
     * @return int|null The live uid, null for records of other workspaces
     */
    protected function toLiveId(array $row, int $workspaceId): ?int
    {
        $recordWorkspace = (int)$row['t3ver_wsid'];
        if ($recordWorkspace !== 0 && $recordWorkspace !== $workspaceId) {
            return null;
        }

        return (int)$row['t3ver_oid'] ?: (int)$row['uid'];
    }

    /**
     * @return int[] Uids of all pages related to the page, directly or through other pages, without the page itself
     */
    public function findGroup(int $pageId, int $workspaceId): array
    {
        $group = [$pageId => true];
        $queue = [$pageId];
        while ($queue !== [] && count($group) < self::MAX_GROUP_SIZE) {
            $current = array_shift($queue);
            foreach ([...$this->findOutgoing($current, $workspaceId), ...$this->findIncoming($current, $workspaceId)] as $relatedId) {
                if (!isset($group[$relatedId])) {
                    $group[$relatedId] = true;
                    $queue[] = $relatedId;
                }
            }
        }
        unset($group[$pageId]);

        return array_keys($group);
    }

    /**
     * @return int Uid of the live page of a workspace version, or the uid itself
     */
    public function getLiveId(int $uid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $liveId = (int)$queryBuilder
            ->select('t3ver_oid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();

        return $liveId > 0 ? $liveId : $uid;
    }

    /**
     * @return int Uid of the workspace version of the page, or the uid of the page itself
     */
    public function getVersionId(int $pageId, int $workspaceId): int
    {
        if ($workspaceId <= 0) {
            return $pageId;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();
        $versionId = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', 0)
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return $versionId !== false ? (int)$versionId : $pageId;
    }
}
