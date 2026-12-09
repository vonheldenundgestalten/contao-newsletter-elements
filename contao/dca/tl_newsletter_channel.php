<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;

PaletteManipulator::create()
    ->addLegend('nl_elements_legend', null, PaletteManipulator::POSITION_APPEND)
    ->addField(['nl_unsubscribePage', 'nl_footer', 'nl_testRecipients'], 'nl_elements_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_newsletter_channel')
;

$GLOBALS['TL_DCA']['tl_newsletter_channel']['fields']['nl_unsubscribePage'] = [
    'inputType' => 'pageTree',
    'foreignKey' => 'tl_page.title',
    'eval' => ['fieldType' => 'radio', 'tl_class' => 'clr'],
    'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
$GLOBALS['TL_DCA']['tl_newsletter_channel']['fields']['nl_footer'] = [
    'inputType' => 'textarea',
    'eval' => ['tl_class' => 'clr'],
    'sql' => ['type' => 'text', 'length' => 65535, 'notnull' => false],
];
$GLOBALS['TL_DCA']['tl_newsletter_channel']['fields']['nl_testRecipients'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'emails', 'maxlength' => 1022, 'tl_class' => 'clr long'],
    'sql' => ['type' => 'string', 'length' => 1022, 'default' => ''],
];
