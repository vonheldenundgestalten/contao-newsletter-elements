<?php

declare(strict_types=1);

use Contao\System;

$common = '{type_legend},type,headline,title;';
$end = ';{invisible_legend:hide},invisible,start,stop';

$GLOBALS['TL_DCA']['tl_content']['palettes']['nl_text'] = $common.'{text_legend},text'.$end;
$GLOBALS['TL_DCA']['tl_content']['palettes']['nl_image'] = $common.'{source_legend},singleSRC,size,nl_imageWidth,overwriteMeta'.$end;
$GLOBALS['TL_DCA']['tl_content']['palettes']['nl_text_image'] = $common.'{text_legend},text;{source_legend},singleSRC,size,nl_imagePosition,overwriteMeta'.$end;
$GLOBALS['TL_DCA']['tl_content']['palettes']['nl_button'] = '{type_legend},type,title;{link_legend},url,linkTitle,nl_buttonStyle,nl_align,nl_buttonNote'.$end;
$GLOBALS['TL_DCA']['tl_content']['palettes']['nl_divider'] = '{type_legend},type,title;{nl_divider_legend},nl_dividerMode,nl_spacing'.$end;

$select = static fn (array $options): array => [
    'inputType' => 'select',
    'options' => $options,
    'reference' => &$GLOBALS['TL_LANG']['tl_content']['nl_options'],
    'eval' => ['tl_class' => 'w50'],
    'sql' => ['type' => 'string', 'length' => 16, 'default' => $options[0]],
];

$GLOBALS['TL_DCA']['tl_content']['fields']['nl_imageWidth'] = $select(['content', 'full']);
$GLOBALS['TL_DCA']['tl_content']['fields']['nl_imagePosition'] = $select(['left', 'right']);
$GLOBALS['TL_DCA']['tl_content']['fields']['nl_buttonStyle'] = $select(['primary', 'secondary']);
$GLOBALS['TL_DCA']['tl_content']['fields']['nl_align'] = $select(['left', 'center']);
$GLOBALS['TL_DCA']['tl_content']['fields']['nl_dividerMode'] = $select(['line', 'space']);
$GLOBALS['TL_DCA']['tl_content']['fields']['nl_spacing'] = $select(['m', 's', 'l']);

$GLOBALS['TL_DCA']['tl_content']['fields']['nl_buttonNote'] = [
    'inputType' => 'text',
    'eval' => ['maxlength' => 255, 'tl_class' => 'w50'],
    'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
];

// News list, only with the news bundle
if (isset(System::getContainer()->getParameter('kernel.bundles')['ContaoNewsBundle'])) {
    $GLOBALS['TL_DCA']['tl_content']['palettes']['__selector__'][] = 'nl_newsMode';
    $GLOBALS['TL_DCA']['tl_content']['palettes']['nl_news_list'] = $common.'{nl_news_legend},nl_newsMode;{nl_display_legend},nl_newsShowImage,size,nl_readMore,nl_mtm'.$end;
    $GLOBALS['TL_DCA']['tl_content']['subpalettes']['nl_newsMode_latest'] = 'nl_newsArchives,nl_newsLimit';
    $GLOBALS['TL_DCA']['tl_content']['subpalettes']['nl_newsMode_since'] = 'nl_newsArchives,nl_newsSince';
    $GLOBALS['TL_DCA']['tl_content']['subpalettes']['nl_newsMode_picked'] = 'nl_newsItems';

    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsMode'] = $select(['picked', 'latest', 'since']);
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsMode']['eval']['submitOnChange'] = true;

    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsArchives'] = [
        'inputType' => 'checkbox',
        'foreignKey' => 'tl_news_archive.title',
        'eval' => ['multiple' => true, 'mandatory' => true, 'tl_class' => 'clr'],
        'sql' => ['type' => 'blob', 'length' => 65535, 'notnull' => false],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsLimit'] = [
        'inputType' => 'text',
        'eval' => ['rgxp' => 'natural', 'tl_class' => 'w50'],
        'sql' => ['type' => 'smallint', 'unsigned' => true, 'default' => 3],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsSince'] = [
        'inputType' => 'text',
        'eval' => ['rgxp' => 'date', 'datepicker' => true, 'mandatory' => true, 'tl_class' => 'w50 wizard'],
        'sql' => ['type' => 'string', 'length' => 10, 'default' => ''],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsItems'] = [
        'inputType' => 'picker',
        'foreignKey' => 'tl_news.headline',
        'eval' => ['multiple' => true, 'mandatory' => true, 'isSortable' => true, 'tl_class' => 'clr'],
        'relation' => ['type' => 'hasMany', 'load' => 'lazy', 'table' => 'tl_news'],
        'sql' => ['type' => 'blob', 'length' => 65535, 'notnull' => false],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_newsShowImage'] = [
        'inputType' => 'checkbox',
        'eval' => ['tl_class' => 'w50 m12'],
        'sql' => ['type' => 'boolean', 'default' => true],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_readMore'] = [
        'inputType' => 'text',
        'eval' => ['maxlength' => 64, 'tl_class' => 'w50'],
        'sql' => ['type' => 'string', 'length' => 64, 'default' => ''],
    ];
    $GLOBALS['TL_DCA']['tl_content']['fields']['nl_mtm'] = [
        'inputType' => 'checkbox',
        'eval' => ['tl_class' => 'w50 m12'],
        'sql' => ['type' => 'boolean', 'default' => true],
    ];
}
