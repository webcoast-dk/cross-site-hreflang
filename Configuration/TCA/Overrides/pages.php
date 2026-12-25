<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use WEBcoast\CrossSiteHreflang\CrossSiteHreflang;

defined('TYPO3') or die();

$ll = 'LLL:EXT:cross_site_hreflang/Resources/Private/Language/locallang_db.xlf:';

ExtensionManagementUtility::addTCAcolumns('pages', [
    CrossSiteHreflang::FIELD => [
        'exclude' => true,
        'label' => $ll . 'pages.' . CrossSiteHreflang::FIELD,
        'description' => $ll . 'pages.' . CrossSiteHreflang::FIELD . '.description',
        // Relations are kept between default language pages, translations are found through them
        'displayCond' => 'FIELD:sys_language_uid:=:0',
        'config' => [
            'type' => 'group',
            'allowed' => 'pages',
            'MM' => CrossSiteHreflang::MM_TABLE,
            'size' => 5,
            'suggestOptions' => [
                'default' => [
                    'additionalSearchFields' => 'nav_title, slug',
                ],
            ],
        ],
    ],
    CrossSiteHreflang::INFO_FIELD => [
        'exclude' => true,
        'label' => $ll . 'pages.' . CrossSiteHreflang::INFO_FIELD,
        'displayCond' => 'FIELD:sys_language_uid:=:0',
        'config' => [
            'type' => 'none',
            'renderType' => 'crossSiteHreflangRelatedPages',
        ],
    ],
]);

$GLOBALS['TCA']['pages']['palettes']['cross_site_hreflang'] = [
    'label' => $ll . 'pages.palette.cross_site_hreflang',
    'showitem' => CrossSiteHreflang::FIELD . ', --linebreak--, ' . CrossSiteHreflang::INFO_FIELD,
];

ExtensionManagementUtility::addToAllTCAtypes('pages', '--palette--;;cross_site_hreflang', '', 'after:canonical_link');
