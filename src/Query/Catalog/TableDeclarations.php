<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * @internal The declarations the driver's and the event's builder share, in call order.
 */
final class TableDeclarations
{
    /** @var list<JoinDeclaration> */
    public array $joins = [];
    /** @var list<ColumnDeclaration> */
    public array $columns = [];

    public function __construct(public readonly string $mainTable)
    {
    }
}
