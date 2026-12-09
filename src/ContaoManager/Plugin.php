<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\NewsBundle\ContaoNewsBundle;
use Contao\NewsletterBundle\ContaoNewsletterBundle;
use VHUG\NewsletterElementsBundle\NewsletterElementsBundle;

class Plugin implements BundlePluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(NewsletterElementsBundle::class)
                // Load after the news bundle (if installed), so the news list can use it
                ->setLoadAfter([ContaoCoreBundle::class, ContaoNewsletterBundle::class, ContaoNewsBundle::class]),
        ];
    }
}
