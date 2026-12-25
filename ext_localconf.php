<?php

declare(strict_types=1);

use WEBcoast\CrossSiteHreflang\Form\Element\RelatedPagesInfoElement;
use WEBcoast\CrossSiteHreflang\Hook\SynchronizeRelationsHook;

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['cross_site_hreflang'] = SynchronizeRelationsHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['cross_site_hreflang'] = SynchronizeRelationsHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1798300000] = [
    'nodeName' => 'crossSiteHreflangRelatedPages',
    'priority' => 40,
    'class' => RelatedPagesInfoElement::class,
];
