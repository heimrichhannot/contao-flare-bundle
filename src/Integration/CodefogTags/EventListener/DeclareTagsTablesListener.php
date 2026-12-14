<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener;

use Contao\Controller;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\CfgTagsJoinAttribute;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsManagersRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsManagersResolver;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(priority: 250)]
readonly class DeclareTagsTablesListener
{
    public function __construct(
        private CfgTagsJoinsRegistry    $tagsJoins,
        private CfgTagsManagersRegistry $managersRegistry,
        private CfgTagsManagersResolver $managersResolver,
        private LoggerInterface         $logger,
    ) {}

    public function __invoke(ListDriverBuildTableCatalogEvent $event): void
    {
        $table = $event->context->dc;
        if (!$columns = $this->managersRegistry->fieldsOf($table)) {
            return;
        }

        Controller::loadDataContainer($table);

        $fields = \array_filter(
            $GLOBALS['TL_DCA'][$table]['fields'] ?? [],
            static fn ($key): bool => \in_array($key, $columns, true),
            mode: \ARRAY_FILTER_USE_KEY
        );

        if (\count($fields) > 1) {
            $this->logger->warning("[FLARE] Multiple codefog tag fields are currently not supported (\"{$table}\").");
            return;
        }

        if (\count($fields) < 1) {
            $this->logger->warning("[FLARE] Codefog tags integration could not find a tags field on {$table}.");
            return;
        }

        $tagsField = \current($columns);

        if (!$manager = $this->managersResolver->get($table, $tagsField)) {
            $this->logger->error(
                "[FLARE] Codefog tags integration could not find a tag manager service for {$table}.{$tagsField}.",
            );
            return;
        }

        $names = TagsTables::declare($event->builder, $table);

        $this->tagsJoins->register($names['tagsAlias'], new CfgTagsJoinAttribute(
            joinTable: $names['joinTable'],
            joinAlias: $names['joinAlias'],
            tagsField: $tagsField,
            dcTable: $table,
            manager: $manager,
        ));
    }
}
