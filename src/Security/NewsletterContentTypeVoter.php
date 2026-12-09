<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Security;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use VHUG\NewsletterElementsBundle\Element\ElementRegistry;

/**
 * Newsletters only offer newsletter elements, and those exist nowhere else.
 */
class NewsletterContentTypeVoter extends AbstractDataContainerVoter
{
    public function __construct(private readonly ElementRegistry $registry)
    {
    }

    protected function getTable(): string
    {
        return 'tl_content';
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        // Reading and deleting stays possible, also for records of a wrong type
        if ($action instanceof ReadAction || $action instanceof DeleteAction) {
            return true;
        }

        $record = array_replace($action instanceof UpdateAction ? $action->getCurrent() : [], (array) $action->getNew());

        if (!isset($record['ptable'], $record['type'])) {
            return true;
        }

        // Nested elements inside other elements are not part of a newsletter
        return ('tl_newsletter' === $record['ptable']) === \in_array($record['type'], $this->registry->getTypes(), true);
    }
}
