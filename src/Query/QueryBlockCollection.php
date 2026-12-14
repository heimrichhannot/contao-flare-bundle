<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

/**
 * @internal What the driver's and the event's builder collect, shared between them, in call order.
 */
final class QueryBlockCollection
{
    /** @var list<array{sql: string, parameters: array<string, mixed>, types: array<string, mixed>}> */
    public array $conditions = [];
    /** @var array<string, array<string, array{mixed, mixed}>> alias => name => [value, type] */
    public array $joinParameters = [];
    /** @var array<string, array<string, array<string, array{mixed, mixed}>>> by alias, column, name */
    public array $columnParameters = [];
}
