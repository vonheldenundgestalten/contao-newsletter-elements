<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;

/**
 * Preselects the image size of an element. A field default cannot depend on the
 * element type, and the type is only chosen after the element has been created.
 */
class DefaultImageSizeListener
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MailImageFactory $images,
    ) {
    }

    #[AsCallback(table: 'tl_content', target: 'config.onsubmit')]
    public function __invoke(DataContainer $dc): void
    {
        $row = $this->connection->fetchAssociative('SELECT type, size FROM tl_content WHERE id=?', [$dc->id]);

        if (!$row || !MailImageFactory::isEmptySize($row['size'])) {
            return;
        }

        if ($size = $this->images->configuredSize($row['type'])) {
            $this->connection->update('tl_content', ['size' => serialize(['', '', $size])], ['id' => $dc->id]);
        }
    }
}
