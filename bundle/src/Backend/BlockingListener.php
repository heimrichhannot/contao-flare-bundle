<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Backend;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\CoreBundle\Routing\ScopeMatcher;
use HeimrichHannot\FlareSandbox\Instance;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Applies {@see BlockingRules} to Contao backend requests only: never in the CLI (load, export, sync) and never on the
 * internal apply endpoint, which have no backend scope.
 */
final class BlockingListener
{
    private ?Instance $instance = null;
    private bool $bannerAdded = false;

    /** @param list<string> $syncedTables */
    public function __construct(
        private readonly ScopeMatcher $scopeMatcher,
        private readonly RequestStack $requestStack,
        private readonly array $syncedTables,
    ) {
    }

    #[AsHook('initializeSystem')]
    public function onInitializeSystem(): void
    {
        if (!$this->isBackendRequest()) {
            return;
        }

        $instance = $this->instance();

        if ($instance->isLead) {
            $GLOBALS['BE_MOD'] = BlockingRules::leadModules($GLOBALS['BE_MOD'] ?? []);
        }

        if (!$this->bannerAdded) {
            $this->bannerAdded = true;
            Banner::add($instance, (string) \getenv('SANDBOX_LEAD'));
        }
    }

    // Late, so DCA extensions of other bundles (e.g. Flare's palettes) are in place already.
    #[AsHook('loadDataContainer', priority: -100)]
    public function onLoadDataContainer(string $table): void
    {
        if (!$this->isBackendRequest() || !isset($GLOBALS['TL_DCA'][$table])) {
            return;
        }

        $instance = $this->instance();
        $dca = $GLOBALS['TL_DCA'][$table];

        if ($instance->isLead && $table === 'tl_content') {
            $this->removeContentTypes(BlockingRules::typesWithFileFields($dca));
        }

        $GLOBALS['TL_DCA'][$table] = BlockingRules::forDca($dca, $instance->isLead, \in_array($table, $this->syncedTables, true));
    }

    /** @param list<string> $types */
    private function removeContentTypes(array $types): void
    {
        foreach ($GLOBALS['TL_CTE'] ?? [] as $group => $elements) {
            foreach ($types as $type) {
                unset($GLOBALS['TL_CTE'][$group][$type]);
            }
        }
    }

    private function isBackendRequest(): bool
    {
        $request = $this->requestStack->getCurrentRequest();

        return null !== $request && $this->scopeMatcher->isBackendRequest($request);
    }

    private function instance(): Instance
    {
        return $this->instance ??= Instance::fromEnvironment();
    }
}
