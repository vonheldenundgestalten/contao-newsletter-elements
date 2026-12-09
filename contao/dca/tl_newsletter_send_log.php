<?php

declare(strict_types=1);

use Contao\DC_Table;

// One row per issue and recipient: nobody gets the same issue twice. Not editable
$GLOBALS['TL_DCA']['tl_newsletter_send_log'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'pid,recipient' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'pid' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'recipient' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
    ],
];
