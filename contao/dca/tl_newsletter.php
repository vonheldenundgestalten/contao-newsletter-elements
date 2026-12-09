<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;

// The elements are children of the issue: they are copied and deleted with it
$GLOBALS['TL_DCA']['tl_newsletter']['config']['ctable'][] = 'tl_content';

// Link images instead of embedding them (smaller mails)
$GLOBALS['TL_DCA']['tl_newsletter']['fields']['externalImages']['default'] = true;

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

// Written by the cron only
foreach ([
    'sendState' => ['type' => 'string', 'length' => 16, 'default' => 'idle'],
    'sendTotal' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
    'sendDone' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
    'sendLock' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
    'sendError' => ['type' => 'string', 'length' => 255, 'default' => ''],
] as $field => $sql) {
    $GLOBALS['TL_DCA']['tl_newsletter']['fields'][$field] = ['eval' => ['doNotCopy' => true], 'sql' => $sql];
}
