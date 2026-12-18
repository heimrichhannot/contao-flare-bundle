<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Reader;

use HeimrichHannot\FlareBundle\Event\ReaderRenderEvent;

/**
 * Gives the readers of the job postings and the news the sandbox templates, by the list's table. Works where the
 * element's template setting would not: Contao 4.13 offers no Twig variants of a fragment's template there.
 */
final class SandboxReaderTemplateListener
{
    public function __invoke(ReaderRenderEvent $event): void
    {
        if (null !== $name = SandboxReaderTemplate::for($event->list->dc)) {
            $event->getTemplate()->setName($name);
        }
    }
}
