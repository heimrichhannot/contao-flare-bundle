<?php

declare(strict_types=1);

// Codefog Tags is only suggested by composer.json and not installed in the dev environment or CI. These stand-ins
// declare the two types the tags integration reads, only where the real bundle is not installed. Load with
// require_once; create the doubles with createStub(), so the tests also pass against the real bundle.

namespace Codefog\TagsBundle\Manager;

if (!\interface_exists(ManagerInterface::class)) {
    interface ManagerInterface
    {
        public function getAllTags(): array;
    }
}

namespace Codefog\TagsBundle;

if (!\class_exists(Tag::class)) {
    class Tag
    {
        public function getValue(): string
        {
            return '';
        }

        public function getName(): string
        {
            return '';
        }
    }
}
