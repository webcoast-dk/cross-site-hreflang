<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Hook;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\SysLog\Action\Database as SystemLogDatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;
use WEBcoast\CrossSiteHreflang\Relation\RelationRepository;

/**
 * Keeps the relations symmetric: if page A gets page B, page B gets page A, and the other way round for removals.
 *
 * The change of the other pages is done with a DataHandler of the same backend user, so it respects the workspace,
 * is recorded in the history and requires the same permissions. Before anything is saved, the hook checks, that the
 * user may edit all affected pages; otherwise the field is not changed at all.
 */
final class SynchronizeRelationsHook
{
    private static bool $synchronizing = false;

    /**
     * Depth of running copy commands: pages created by them are copies
     */
    private static int $copying = 0;

    /**
     * @var array<string|int, array{added: int[], removed: int[]}>
     */
    private array $pendingChanges = [];

    public function __construct(
        private readonly RelationRepository $relationRepository,
    ) {}

    public function processDatamap_preProcessFieldArray(array &$fieldArray, string $table, string|int $id, DataHandler $dataHandler): void
    {
        if ($table !== 'pages' || self::$synchronizing || !array_key_exists(CrossSiteHreflang::FIELD, $fieldArray)) {
            return;
        }
        $pageId = MathUtility::canBeInterpretedAsInteger($id) ? (int)$id : 0;
        // A copy is a new page, it doesn't belong to the group of the original
        if (self::$copying > 0 && !MathUtility::canBeInterpretedAsInteger($id)) {
            unset($fieldArray[CrossSiteHreflang::FIELD]);
            return;
        }
        // Relations are only kept for default language pages
        $languageId = $pageId > 0 ? (int)(BackendUtility::getRecord('pages', $pageId, 'sys_language_uid')['sys_language_uid'] ?? 0) : (int)($fieldArray['sys_language_uid'] ?? 0);
        if ($languageId > 0) {
            unset($fieldArray[CrossSiteHreflang::FIELD]);
            return;
        }
        $workspaceId = (int)$dataHandler->BE_USER->workspace;
        $new = array_values(array_diff($this->parsePageIds($fieldArray[CrossSiteHreflang::FIELD]), [$pageId]));
        $fieldArray[CrossSiteHreflang::FIELD] = implode(',', $new);
        $old = $pageId > 0 ? $this->relationRepository->findOutgoing($pageId, $workspaceId) : [];
        $added = array_values(array_diff($new, $old));
        $removed = array_values(array_diff($old, $new));
        if ($added === [] && $removed === []) {
            return;
        }

        $deniedPages = array_filter([...$added, ...$removed], fn(int $relatedPageId): bool => !$this->mayEdit($dataHandler->BE_USER, $relatedPageId));
        if ($deniedPages !== []) {
            unset($fieldArray[CrossSiteHreflang::FIELD]);
            $dataHandler->log(
                'pages',
                $pageId,
                SystemLogDatabaseAction::UPDATE,
                null,
                SystemLogErrorClassification::USER_ERROR,
                'The pages in other languages were not changed: you have no permission to edit the pages {pages}, which are changed as well.',
                null,
                ['pages' => implode(', ', $deniedPages)]
            );
            return;
        }
        $this->pendingChanges[$id] = ['added' => $added, 'removed' => $removed];
    }

    public function processDatamap_afterDatabaseOperations(string $status, string $table, string|int $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if ($table !== 'pages') {
            return;
        }
        $pageId = (int)($dataHandler->substNEWwithIDs[$id] ?? $id);
        // In a workspace, the hook is called with the uid of the workspace version
        $liveId = $this->relationRepository->getLiveId($pageId);
        $key = isset($this->pendingChanges[$id]) ? $id : $liveId;
        if (!isset($this->pendingChanges[$key])) {
            return;
        }
        $changes = $this->pendingChanges[$key];
        unset($this->pendingChanges[$key]);
        $pageId = $liveId;
        if ($pageId <= 0) {
            return;
        }
        $workspaceId = (int)$dataHandler->BE_USER->workspace;

        $data = [];
        foreach ($changes['added'] as $relatedPageId) {
            $relations = $this->relationRepository->findOutgoing($relatedPageId, $workspaceId);
            if (!in_array($pageId, $relations, true)) {
                $data['pages'][$relatedPageId][CrossSiteHreflang::FIELD] = implode(',', [...$relations, $pageId]);
            }
        }
        foreach ($changes['removed'] as $relatedPageId) {
            $relations = $this->relationRepository->findOutgoing($relatedPageId, $workspaceId);
            if (in_array($pageId, $relations, true)) {
                $data['pages'][$relatedPageId][CrossSiteHreflang::FIELD] = implode(',', array_diff($relations, [$pageId]));
            }
        }
        if ($data === []) {
            return;
        }

        self::$synchronizing = true;
        try {
            $localDataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $localDataHandler->start($data, [], $dataHandler->BE_USER);
            $localDataHandler->process_datamap();
            $dataHandler->errorLog = array_merge($dataHandler->errorLog, $localDataHandler->errorLog);
        } finally {
            self::$synchronizing = false;
        }
    }

    public function processCmdmap_preProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($command === 'copy') {
            self::$copying++;
        }
    }

    public function processCmdmap_postProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($command === 'copy') {
            self::$copying = max(0, self::$copying - 1);
        }
    }

    /**
     * @return int[]
     */
    private function parsePageIds(mixed $value): array
    {
        $items = is_array($value) ? $value : GeneralUtility::trimExplode(',', (string)$value, true);
        $pageIds = [];
        foreach ($items as $item) {
            $item = (string)$item;
            if (str_starts_with($item, 'pages_')) {
                $item = substr($item, 6);
            }
            if (MathUtility::canBeInterpretedAsInteger($item) && (int)$item > 0) {
                $pageIds[] = (int)$item;
            }
        }

        return array_values(array_unique($pageIds));
    }

    private function mayEdit(BackendUserAuthentication $backendUser, int $pageId): bool
    {
        if ($backendUser->isAdmin()) {
            return true;
        }
        $page = BackendUtility::getRecord('pages', $pageId);
        if (!is_array($page)) {
            // A page, which doesn't exist anymore, can be removed
            return true;
        }

        return $backendUser->check('non_exclude_fields', 'pages:' . CrossSiteHreflang::FIELD)
            && $backendUser->doesUserHaveAccess($page, Permission::PAGE_EDIT)
            && (method_exists($backendUser, 'checkRecordEditAccess')
                // TYPO3 14.2+
                ? $backendUser->checkRecordEditAccess('pages', $page)->isAllowed
                : $backendUser->recordEditAccessInternals('pages', $page));
    }
}
