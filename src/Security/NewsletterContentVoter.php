<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Security;

use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDynamicPtableVoter;
use Contao\NewsletterBundle\Security\ContaoNewsletterPermissions;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Elements of an issue require access to its channel.
 */
class NewsletterContentVoter extends AbstractDynamicPtableVoter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly Connection $connection,
    ) {
        parent::__construct($connection);
    }

    protected function getTable(): string
    {
        return 'tl_content';
    }

    protected function hasAccessToRecord(TokenInterface $token, string $table, int $id): bool
    {
        if ('tl_newsletter' !== $table) {
            return true;
        }

        if (!$this->accessDecisionManager->decide($token, [ContaoNewsletterPermissions::USER_CAN_ACCESS_MODULE])) {
            return false;
        }

        $channelId = (int) $this->connection->fetchOne('SELECT pid FROM tl_newsletter WHERE id=?', [$id]);

        return $channelId
            && $this->accessDecisionManager->decide($token, [ContaoNewsletterPermissions::USER_CAN_EDIT_CHANNEL], $channelId);
    }
}
