<?php

declare(strict_types=1);

namespace WEBcoast\CrossSiteHreflang\Form\Element;

use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Utility\MathUtility;
use WEBcoast\CrossSiteHreflang\Hreflang\Alternate;
use WEBcoast\CrossSiteHreflang\Hreflang\AlternateResolver;
use WEBcoast\CrossSiteHreflang\Relation\RelationRepository;

/**
 * Shows the group of the page with all hreflang links, which result from it, and the reasons for missing links
 */
class RelatedPagesInfoElement extends AbstractFormElement
{
    private const LL = 'LLL:EXT:cross_site_hreflang/Resources/Private/Language/locallang_db.xlf:';

    public function __construct(
        private readonly RelationRepository $relationRepository,
        private readonly AlternateResolver $alternateResolver,
        private readonly Context $context,
    ) {}

    public function render(): array
    {
        $resultArray = $this->initializeResultArray();
        $uid = $this->data['databaseRow']['uid'] ?? null;
        if (!MathUtility::canBeInterpretedAsInteger($uid)) {
            $resultArray['html'] = $this->wrap($this->message('info.notSaved'));
            return $resultArray;
        }
        $pageId = (int)($this->data['databaseRow']['t3ver_oid'] ?? 0) ?: (int)$uid;
        $workspaceId = (int)$this->context->getPropertyFromAspect('workspace', 'id', 0);
        $group = $this->relationRepository->findGroup($pageId, $workspaceId);
        if ($group === []) {
            $resultArray['html'] = $this->wrap($this->message('info.noRelations'));
            return $resultArray;
        }

        $currentSite = $this->alternateResolver->findSite($pageId);
        $rows = [];
        $currentCodes = [];
        if ($currentSite !== null) {
            foreach ($currentSite->getLanguages() as $language) {
                $available = $this->alternateResolver->resolveAlternate($pageId, $currentSite, $language, $this->context);
                $rows[] = [$this->pageTitle($pageId) . ' (' . $this->translate('info.currentPage') . ')', $currentSite->getIdentifier(), $available?->hreflang ?? $language->getHreflang(), $available?->url, $available === null ? $this->translate('info.notAvailable') : ''];
                if ($available !== null) {
                    $currentCodes[] = $available->hreflang;
                }
            }
        }

        $alternates = [];
        foreach ($group as $relatedPageId) {
            $site = $this->alternateResolver->findSite($relatedPageId);
            if ($site === null || $site->getIdentifier() === $currentSite?->getIdentifier()) {
                $rows[] = [$this->pageTitle($relatedPageId), $site?->getIdentifier() ?? '', '', null, $this->translate($site === null ? 'info.noSite' : 'info.sameSite')];
                continue;
            }
            foreach ($site->getLanguages() as $language) {
                $alternate = $this->alternateResolver->resolveAlternate($relatedPageId, $site, $language, $this->context);
                if ($alternate === null) {
                    $rows[] = [$this->pageTitle($relatedPageId), $site->getIdentifier(), $language->getHreflang(), null, $this->translate('info.notAvailable')];
                } else {
                    $alternates[] = $alternate;
                    $rows[] = $alternate;
                }
            }
        }
        [, $rejected] = $this->alternateResolver->removeConflicts($currentCodes, $alternates);

        $html = '<table class="table table-sm table-striped"><thead><tr>'
            . '<th>' . htmlspecialchars($this->translate('info.page')) . '</th>'
            . '<th>' . htmlspecialchars($this->translate('info.site')) . '</th>'
            . '<th>' . htmlspecialchars($this->translate('info.hreflang')) . '</th>'
            . '<th>URL</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            if ($row instanceof Alternate) {
                $row = [$this->pageTitle($row->pageId), $row->siteIdentifier, $row->hreflang, $row->url, in_array($row, $rejected, true) ? $this->translate('info.conflict') : ''];
            }
            [$title, $site, $hreflang, $url, $note] = $row;
            $html .= '<tr' . ($note !== '' ? ' class="text-body-secondary"' : '') . '>'
                . '<td>' . htmlspecialchars($title) . '</td>'
                . '<td>' . htmlspecialchars($site) . '</td>'
                . '<td><code>' . htmlspecialchars($hreflang) . '</code></td>'
                . '<td>' . ($url !== null ? htmlspecialchars($url) : '') . ($note !== '' ? ($url !== null ? '<br>' : '') . '<em>' . htmlspecialchars($note) . '</em>' : '') . '</td>'
                . '</tr>';
        }
        $html .= '</tbody></table>';
        $resultArray['html'] = $this->wrap($html);

        return $resultArray;
    }

    private function wrap(string $content): string
    {
        $fieldInformation = $this->renderFieldInformation();

        return $this->renderLabel('') . '<div class="formengine-field-item t3js-formengine-field-item">' . $fieldInformation['html'] . $content . '</div>';
    }

    private function message(string $key): string
    {
        return '<p class="text-body-secondary">' . htmlspecialchars($this->translate($key)) . '</p>';
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(self::LL . $key);
    }

    private function pageTitle(int $pageId): string
    {
        $page = BackendUtility::getRecordWSOL('pages', $pageId);

        return is_array($page) ? BackendUtility::getRecordTitle('pages', $page) . ' [' . $pageId . ']' : '[' . $pageId . ']';
    }
}
