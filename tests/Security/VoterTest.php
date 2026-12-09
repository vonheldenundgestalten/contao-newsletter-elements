<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Security;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use VHUG\NewsletterElementsBundle\Element\ElementRegistry;
use VHUG\NewsletterElementsBundle\Security\NewsletterContentTypeVoter;

class VoterTest extends TestCase
{
    #[DataProvider('actionProvider')]
    public function testSeparatesNewsletterElements(object $action, int $expected): void
    {
        $voter = new NewsletterContentTypeVoter(new ElementRegistry(new ServiceLocator([]), ['nl_text']));

        $this->assertSame($expected, $voter->vote($this->createStub(TokenInterface::class), $action, [ContaoCorePermissions::DC_PREFIX.'tl_content']));
    }

    public static function actionProvider(): iterable
    {
        $create = static fn (string $ptable, string $type) => new CreateAction('tl_content', ['ptable' => $ptable, 'pid' => 1, 'type' => $type]);

        yield 'newsletter element in newsletter' => [$create('tl_newsletter', 'nl_text'), VoterInterface::ACCESS_ABSTAIN];
        yield 'article element in newsletter' => [$create('tl_newsletter', 'text'), VoterInterface::ACCESS_DENIED];
        yield 'newsletter element in article' => [$create('tl_article', 'nl_text'), VoterInterface::ACCESS_DENIED];
        yield 'article element in article' => [$create('tl_article', 'text'), VoterInterface::ACCESS_ABSTAIN];
        yield 'pasting an article element' => [
            new UpdateAction('tl_content', ['ptable' => 'tl_article', 'type' => 'text'], ['ptable' => 'tl_newsletter', 'pid' => 1]),
            VoterInterface::ACCESS_DENIED,
        ];
        yield 'deleting a wrong element' => [new DeleteAction('tl_content', ['ptable' => 'tl_newsletter', 'type' => 'text']), VoterInterface::ACCESS_ABSTAIN];
    }
}
