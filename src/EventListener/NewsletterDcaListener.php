<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\EventListener;

use Contao\Config;
use Contao\CoreBundle\Cron\Cron;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use Contao\Date;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

class NewsletterDcaListener
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'contao.cron')]
        private readonly Cron $cron,
    ) {
    }

    #[AsCallback(table: 'tl_newsletter', target: 'config.onload')]
    public function onLoad(DataContainer|null $dc = null): void
    {
        $this->decorateLabel();

        $request = $this->requestStack->getCurrentRequest();
        $id = (int) ($request?->query->get('id') ?? 0);
        $key = $request?->query->get('key');
        $edit = 'edit' === $request?->query->get('act');

        if (!$id || 'tl_newsletter' !== $request->query->get('table') && !$edit) {
            return;
        }

        if ('send' !== $key && !$edit) {
            return;
        }

        $row = $this->connection->fetchAssociative('SELECT * FROM tl_newsletter WHERE id=?', [$id]);

        if (!$row) {
            return;
        }

        $messages = $this->framework->getAdapter(Message::class);

        // A manual send must not run next to or on top of a scheduled send
        if ('send' === $key && \in_array($row['sendState'], ['sending', 'failed'], true)) {
            $messages->addError($this->trans('nlSendBlocked'));

            throw new RedirectResponseException($this->listUrl($row));
        }

        if ($this->countElements($id)) {
            if ('send' === $key) {
                $messages->addInfo($this->trans('nlSendElements'));
            } else {
                // With elements the content field is only the teaser
                $GLOBALS['TL_LANG']['tl_newsletter']['content'] = [$this->trans('nlTeaser'), $this->trans('nlTeaserHelp')];
            }
        }

        if ('send' === $key && $row['sendApproved']) {
            $messages->addInfo($this->trans('nlSendScheduled'));
        }

        if (!$edit) {
            return;
        }

        if ('idle' !== $row['sendState'] || $row['sendApproved']) {
            $messages->addInfo(StringUtil::specialchars($this->describeState($row)));

            if ($row['sendError']) {
                $messages->addError(StringUtil::specialchars($row['sendError']));
            }
        }

        if ($row['sendApproved'] && !$this->cron->hasMinutelyCliCron()) {
            $messages->addInfo($this->trans('nlNoCron'));
        }
    }

    #[AsCallback(table: 'tl_newsletter', target: 'list.operations.nlContinue.button')]
    public function continueButton(DataContainerOperation $operation): void
    {
        if ('failed' !== ($operation->getRecord()['sendState'] ?? null)) {
            $operation->hide();
        }
    }

    #[AsCallback(table: 'tl_newsletter', target: 'list.operations.nlCancel.button')]
    public function cancelButton(DataContainerOperation $operation): void
    {
        if (empty($operation->getRecord()['sendApproved']) || 'sent' === ($operation->getRecord()['sendState'] ?? null)) {
            $operation->hide();
        }
    }

    /**
     * Saving a dry run or a cancelled issue again allows the next scheduled send.
     */
    #[AsCallback(table: 'tl_newsletter', target: 'config.onsubmit')]
    public function onSubmit(DataContainer $dc): void
    {
        $this->connection->executeStatement(
            "UPDATE tl_newsletter SET sendState='idle', sendError='' WHERE id=? AND sendState='dryrun'",
            [$dc->id],
        );
    }

    #[AsCallback(table: 'tl_newsletter', target: 'config.ondelete')]
    public function onDelete(DataContainer $dc): void
    {
        $this->connection->delete('tl_newsletter_send_log', ['pid' => $dc->id]);
    }

    /**
     * Adds the number of elements and the send state to the list label. Core returns
     * an array in Contao 5 and a RecordLabel in Contao 6.
     */
    private function decorateLabel(): void
    {
        $original = $GLOBALS['TL_DCA']['tl_newsletter']['list']['label']['label_callback'] ?? null;

        if (!\is_array($original)) {
            return;
        }

        $GLOBALS['TL_DCA']['tl_newsletter']['list']['label']['label_callback'] = function (array $row, ...$arguments) use ($original) {
            $label = System::importStatic($original[0])->{$original[1]}($row, ...$arguments);
            $count = $this->countElements((int) $row['id']);
            $info = [$count ? \sprintf($this->trans('nlElementCount'), $count) : $this->trans('nlClassic')];

            if ('idle' !== $row['sendState'] || $row['sendApproved']) {
                $info[] = $this->describeState($row);
            }

            $suffix = ' <span class="label-info">['.StringUtil::specialchars(implode(', ', $info)).']</span>';

            if ('failed' === $row['sendState']) {
                $suffix = '<span style="color:var(--red,#c33)">'.$suffix.'</span>';
            }

            if ($label instanceof RecordLabel) {
                $label->htmlLabel = ($label->htmlLabel ?? StringUtil::specialchars($label->label)).$suffix;
            } else {
                $label = (array) $label;
                $label[0] .= $suffix;
            }

            return $label;
        };
    }

    private function describeState(array $row): string
    {
        $date = static fn (mixed $time): string => $time ? Date::parse(Config::get('datimFormat'), (int) $time) : '-';

        return match (true) {
            'sending' === $row['sendState'] => \sprintf($this->trans('nlStateSending'), $row['sendDone'], $row['sendTotal']),
            'failed' === $row['sendState'] => \sprintf($this->trans('nlStateFailed'), $row['sendDone'], $row['sendTotal']),
            'sent' === $row['sendState'] => \sprintf($this->trans('nlStateSent'), $date($row['date'])),
            'dryrun' === $row['sendState'] => $this->trans('nlStateDryRun'),
            (bool) $row['sendTestOnly'] => \sprintf($this->trans('nlStateTestPlanned'), $date($row['sendAt'])),
            default => \sprintf($this->trans('nlStatePlanned'), $date($row['sendAt'])),
        };
    }

    private function countElements(int $id): int
    {
        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM tl_content WHERE pid=? AND ptable='tl_newsletter' AND invisible=0",
            [$id],
        );
    }

    private function listUrl(array $row): string
    {
        $request = $this->requestStack->getCurrentRequest();

        return $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo().'?do=newsletter&table=tl_newsletter&id='.$row['pid'];
    }

    private function trans(string $key): string
    {
        return $this->translator->trans('MSC.'.$key, [], 'contao_default');
    }
}
