<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;

// The elements are children of the issue: they are copied and deleted with it
$GLOBALS['TL_DCA']['tl_newsletter']['config']['ctable'][] = 'tl_content';

PaletteManipulator::create()
    ->addLegend('nl_schedule_legend', null, PaletteManipulator::POSITION_APPEND)
    ->addField(['sendAt', 'sendTestOnly', 'sendApproved'], 'nl_schedule_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_newsletter')
;

$GLOBALS['TL_DCA']['tl_newsletter']['list']['operations']['nlPreview'] = [
    'href' => 'key=nlPreview',
    'icon' => 'preview.svg',
    'attributes' => 'target="_blank" data-turbo="false"',
    'primary' => true,
];
$GLOBALS['TL_DCA']['tl_newsletter']['list']['operations']['nlContinue'] = [
    'href' => 'key=nlContinue',
    'icon' => 'bundles/contaonewsletter/send.svg',
];
$GLOBALS['TL_DCA']['tl_newsletter']['list']['operations']['nlCancel'] = [
    'href' => 'key=nlCancel',
    'icon' => 'invisible.svg',
];

$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sendAt'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'datim', 'datepicker' => true, 'doNotCopy' => true, 'tl_class' => 'w50 wizard'],
    'sql' => ['type' => 'string', 'length' => 10, 'default' => ''],
];
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sendTestOnly'] = [
    'inputType' => 'checkbox',
    'eval' => ['doNotCopy' => true, 'tl_class' => 'w50 m12'],
    'sql' => ['type' => 'boolean', 'default' => false],
];
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sendApproved'] = [
    'inputType' => 'checkbox',
    'filter' => true,
    'eval' => ['doNotCopy' => true, 'tl_class' => 'w50 clr'],
    'sql' => ['type' => 'boolean', 'default' => false],
];

// Written by the cron only. inputType + readonly make them readable (never writable) through the Contao API/MCP,
// they are not in any palette, so the backend form does not show them.
foreach ([
    'sendState' => [['type' => 'string', 'length' => 16, 'default' => 'idle'], ['maxlength' => 16]],
    'sendTotal' => [['type' => 'integer', 'unsigned' => true, 'default' => 0], ['rgxp' => 'natural']],
    'sendDone' => [['type' => 'integer', 'unsigned' => true, 'default' => 0], ['rgxp' => 'natural']],
    'sendError' => [['type' => 'string', 'length' => 255, 'default' => ''], ['maxlength' => 255]],
] as $field => [$sql, $eval]) {
    $GLOBALS['TL_DCA']['tl_newsletter']['fields'][$field] = [
        'inputType' => 'text',
        'eval' => $eval + ['readonly' => true, 'doNotCopy' => true],
        'sql' => $sql,
    ];
}
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sendLock'] = [
    'eval' => ['doNotCopy' => true],
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];

// Core fields, also exposed read-only: sent flag and time of the completed send
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sent']['inputType'] = 'checkbox';
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['sent']['eval']['readonly'] = true;
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['date']['inputType'] = 'text';
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['date']['eval']['rgxp'] = 'datim';
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['date']['eval']['readonly'] = true;
