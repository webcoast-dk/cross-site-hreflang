<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Cross-site hreflang',
    'description' => 'hreflang links between pages of different TYPO3 sites, e.g. one site per language or country',
    'category' => 'fe',
    'state' => 'stable',
    'author' => 'Thorben Nissen',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.3.99',
            'seo' => '13.4.0-14.3.99',
        ],
    ],
];
