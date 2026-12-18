<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Contao\DataContainer;
use Contao\DC_Table;

// The departments of the sandbox's job board (the postings' archives). Same table on every Contao version; only the
// list operations differ: 4.13 needs them spelled out, 5.x adds its defaults when the key is missing.
$GLOBALS['TL_DCA']['tl_sandbox_job_archive'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ctable' => ['tl_sandbox_job'],
        'switchToEdit' => true,
        'enableVersioning' => true,
        'markAsCopy' => 'title',
        'sql' => [
            'keys' => [
                'id' => 'primary',
            ],
        ],
    ],
    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTED,
            'fields' => ['title'],
            'flag' => DataContainer::SORT_INITIAL_LETTER_ASC,
            'panelLayout' => 'search,limit',
        ],
        'label' => [
            'fields' => ['title'],
            'format' => '%s',
        ],
    ],
    'palettes' => [
        'default' => '{title_legend},title',
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'tstamp' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'title' => [
            'exclude' => true,
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => "varchar(255) NOT NULL default ''",
        ],
    ],
];

if (version_compare((string) InstalledVersions::getVersion('contao/core-bundle'), '5.0', '<')) {
    $GLOBALS['TL_DCA']['tl_sandbox_job_archive']['list']['global_operations'] = [
        'all' => [
            'href' => 'act=select',
            'class' => 'header_edit_all',
            'attributes' => 'onclick="Backend.getScrollOffset()" accesskey="e"',
        ],
    ];
    $GLOBALS['TL_DCA']['tl_sandbox_job_archive']['list']['operations'] = [
        // 5.x's keys, so the labels in the language file fit both: `children` opens the postings, `edit` the settings.
        'children' => ['href' => 'table=tl_sandbox_job', 'icon' => 'edit.svg'],
        'edit' => ['href' => 'act=edit', 'icon' => 'header.svg'],
        'copy' => ['href' => 'act=copy', 'icon' => 'copy.svg'],
        'delete' => [
            'href' => 'act=delete',
            'icon' => 'delete.svg',
            'attributes' => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? null)
                . '\'))return false;Backend.getScrollOffset()"',
        ],
        'show' => ['href' => 'act=show', 'icon' => 'show.svg'],
    ];
}
