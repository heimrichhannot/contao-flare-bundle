<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Reader;

use HeimrichHannot\FlareBundle\Event\ReaderRenderEvent;

/**
 * Gives the job postings' reader the sandbox template, by the list's table. Works where the element's template setting
 * would not: Contao 4.13 offers no Twig variants of a fragment's template there.
 */
final class JobReaderTemplateListener
{
    public function __invoke(ReaderRenderEvent $event): void
    {
        if (null !== $name = JobReaderTemplate::for($event->list->dc)) {
            $event->getTemplate()->setName($name);
        }
    }
}
