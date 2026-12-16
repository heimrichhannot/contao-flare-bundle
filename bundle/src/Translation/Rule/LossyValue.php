<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rule;

/**
 * Thrown by a {@see ConvertValue} converter whose target can only approximate the value: the translator writes the
 * replacement and warns with the reason.
 */
final class LossyValue extends \RuntimeException
{
    public function __construct(
        public readonly mixed $replacement,
        string $reason,
    ) {
        parent::__construct($reason);
    }
}
