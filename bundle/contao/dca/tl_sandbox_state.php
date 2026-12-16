<?php

declare(strict_types=1);

// The sandbox's sync state (HeimrichHannot\FlareSandbox\Sync\State): one row per name. No backend module.
$GLOBALS['TL_DCA']['tl_sandbox_state'] = [
    'config' => [
        'dataContainer' => \Contao\DC_Table::class,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'name' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'tstamp' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'name' => ['sql' => "varchar(64) NOT NULL default ''"],
        'value' => ['sql' => 'mediumtext NULL'],
    ],
];
