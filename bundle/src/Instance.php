<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox;

use Composer\InstalledVersions;

final readonly class Instance
{
    public function __construct(
        public string $name,
        public string $contaoVersion,
        public bool $isLead,
        /** the lead's instance name (SANDBOX_LEAD) */
        public string $lead = '',
    ) {}

    /**
     * @param string|null $contaoVersion the installed contao/core-bundle version; read from Composer when null
     */
    public static function fromEnvironment(?string $contaoVersion = null): self
    {
        $name = \getenv('SANDBOX_INSTANCE');
        if (!\is_string($name) || $name === '') {
            throw new \RuntimeException('The environment variable SANDBOX_INSTANCE is not set.');
        }

        $contaoVersion ??= InstalledVersions::getVersion('contao/core-bundle')
            ?? throw new \RuntimeException('contao/core-bundle is not installed.');

        $lead = (string) \getenv('SANDBOX_LEAD');

        return new self($name, $contaoVersion, $lead === $name, $lead);
    }

    /** `major.minor` of the Contao version, e.g. `5.7`. */
    public function versionKey(): string
    {
        if (!\preg_match('/^v?(\d+)\.(\d+)/', $this->contaoVersion, $m)) {
            throw new \UnexpectedValueException(\sprintf('Unexpected Contao version "%s".', $this->contaoVersion));
        }

        return $m[1] . '.' . $m[2];
    }
}
