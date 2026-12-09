<?php

declare(strict_types=1);

use VHUG\NewsletterElementsBundle\Backend\NewsletterActions;
use VHUG\NewsletterElementsBundle\Module\NewsletterReader;

// The elements of an issue are edited in the newsletter module
$GLOBALS['BE_MOD']['content']['newsletter']['tables'][] = 'tl_content';
$GLOBALS['BE_MOD']['content']['newsletter']['nlPreview'] = [NewsletterActions::class, 'preview'];
$GLOBALS['BE_MOD']['content']['newsletter']['nlContinue'] = [NewsletterActions::class, 'continueSend'];
$GLOBALS['BE_MOD']['content']['newsletter']['nlCancel'] = [NewsletterActions::class, 'cancelSend'];

// Web view shows the elements as well
$GLOBALS['FE_MOD']['newsletter']['newsletterreader'] = NewsletterReader::class;
