<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Contao\DataContainer;
use Contao\DC_Table;
use Contao\Input;
use Contao\System;
use HeimrichHannot\FlareSandbox\Backend\JobAlias;
use HeimrichHannot\FlareSandbox\Model\JobModel;

// The postings of the sandbox's job board: a teaser, filterable facts, and content elements as children (like
// tl_article). Same table on every Contao version; only the list operations differ (see tl_sandbox_job_archive).
$GLOBALS['TL_DCA']['tl_sandbox_job'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ptable' => 'tl_sandbox_job_archive',
        'ctable' => ['tl_content'],
        'switchToEdit' => true,
        'enableVersioning' => true,
        'markAsCopy' => 'title',
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'alias' => 'index',
                'pid,published,start,stop' => 'index',
            ],
        ],
    ],
    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_PARENT,
            'fields' => ['date DESC'],
            'headerFields' => ['title'],
            'panelLayout' => 'filter;sort,search,limit',
        ],
        'label' => [
            'fields' => ['title', 'location'],
            'format' => '%s <span class="label-info">[%s]</span>',
        ],
    ],
    'palettes' => [
        'default' => '{title_legend},title,alias;{job_legend},employmentType,location,remote,vacancies,date;'
            . '{salary_legend},salaryMin,salaryMax;{teaser_legend},teaser;{publish_legend},published,start,stop',
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'pid' => [
            'foreignKey' => 'tl_sandbox_job_archive.title',
            'relation' => ['type' => 'belongsTo', 'load' => 'lazy'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'tstamp' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'title' => [
            'exclude' => true,
            'search' => true,
            'sorting' => true,
            'flag' => DataContainer::SORT_INITIAL_LETTER_ASC,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'alias' => [
            'exclude' => true,
            'search' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'alias', 'doNotCopy' => true, 'maxlength' => 255,
                'tl_class' => 'w50'],
            // Generated from the title when left empty, avoiding taken aliases (as core does for news).
            'save_callback' => [
                static function (mixed $value, DataContainer $dc): string {
                    $exists = static fn (string $alias): bool => false !== System::getContainer()
                        ->get('database_connection')
                        ->fetchOne(
                            'SELECT id FROM tl_sandbox_job WHERE alias = ? AND id != ?',
                            [$alias, (int) $dc->id],
                        );
                    $title = (string) (Input::post('title') ?? JobModel::findById($dc->id)?->title ?? '');

                    return JobAlias::resolve(
                        (string) $value,
                        $title,
                        $exists,
                        static fn (string $text, callable $check): string => System::getContainer()
                            ->get('contao.slug')
                            ->generate($text, [], $check),
                    );
                },
            ],
            'sql' => "varchar(255) BINARY NOT NULL default ''",
        ],
        'employmentType' => [
            'exclude' => true,
            'filter' => true,
            'inputType' => 'select',
            'options' => ['full_time', 'part_time', 'contract', 'internship', 'working_student'],
            'reference' => &$GLOBALS['TL_LANG']['tl_sandbox_job']['employmentTypes'],
            'eval' => ['mandatory' => true, 'tl_class' => 'w50'],
            'sql' => "varchar(32) NOT NULL default ''",
        ],
        'location' => [
            'exclude' => true,
            'search' => true,
            'filter' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 128, 'tl_class' => 'w50'],
            'sql' => "varchar(128) NOT NULL default ''",
        ],
        'remote' => [
            'exclude' => true,
            'filter' => true,
            'inputType' => 'checkbox',
            'eval' => ['tl_class' => 'w50 m12'],
            'sql' => "char(1) NOT NULL default ''",
        ],
        'vacancies' => [
            'exclude' => true,
            'inputType' => 'text',
            'default' => 1,
            'eval' => ['rgxp' => 'natural', 'maxlength' => 4, 'tl_class' => 'w50'],
            'sql' => 'int(10) unsigned NOT NULL default 1',
        ],
        'date' => [
            'exclude' => true,
            'sorting' => true,
            'flag' => DataContainer::SORT_MONTH_DESC,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'date', 'mandatory' => true, 'datepicker' => true, 'tl_class' => 'w50 wizard'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'salaryMin' => [
            'exclude' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'natural', 'maxlength' => 10, 'tl_class' => 'w50'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'salaryMax' => [
            'exclude' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'natural', 'maxlength' => 10, 'tl_class' => 'w50'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'teaser' => [
            'exclude' => true,
            'search' => true,
            'inputType' => 'textarea',
            'eval' => ['rte' => 'tinyMCE', 'tl_class' => 'clr'],
            'sql' => 'text NULL',
        ],
        'published' => [
            'exclude' => true,
            'toggle' => true,
            'filter' => true,
            'inputType' => 'checkbox',
            'eval' => ['doNotCopy' => true],
            'sql' => "char(1) NOT NULL default ''",
        ],
        'start' => [
            'exclude' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'],
            'sql' => "varchar(10) NOT NULL default ''",
        ],
        'stop' => [
            'exclude' => true,
            'inputType' => 'text',
            'eval' => ['rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'],
            'sql' => "varchar(10) NOT NULL default ''",
        ],
    ],
];

if (version_compare((string) InstalledVersions::getVersion('contao/core-bundle'), '5.0', '<')) {
    $GLOBALS['TL_DCA']['tl_sandbox_job']['list']['global_operations'] = [
        'all' => [
            'href' => 'act=select',
            'class' => 'header_edit_all',
            'attributes' => 'onclick="Backend.getScrollOffset()" accesskey="e"',
        ],
    ];
    $GLOBALS['TL_DCA']['tl_sandbox_job']['list']['operations'] = [
        // 5.x's keys, so the labels in the language file fit both: `children` opens the content, `edit` the settings.
        'children' => ['href' => 'table=tl_content', 'icon' => 'edit.svg'],
        'edit' => ['href' => 'act=edit', 'icon' => 'header.svg'],
        'copy' => ['href' => 'act=paste&amp;mode=copy', 'icon' => 'copy.svg'],
        'cut' => ['href' => 'act=paste&amp;mode=cut', 'icon' => 'cut.svg'],
        'delete' => [
            'href' => 'act=delete',
            'icon' => 'delete.svg',
            'attributes' => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? null)
                . '\'))return false;Backend.getScrollOffset()"',
        ],
        'toggle' => ['href' => 'act=toggle&amp;field=published', 'icon' => 'visible.svg', 'showInHeader' => true],
        'show' => ['href' => 'act=show', 'icon' => 'show.svg'],
    ];
}
